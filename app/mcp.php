<?php
require_once __DIR__ . '/mcp-tools.php';

const MCP_MODERN = '2026-07-28';
const MCP_LEGACY = ['2025-11-25', '2025-06-18', '2025-03-26'];
const MCP_INFO = ['name' => 'stellenbosch-weather', 'version' => '1.1.0',
    'websiteUrl' => WEATHER_URL . '/api/#mcp'];
const MCP_INSTRUCTIONS = 'Discover stations first. Keep stations separate, quote the source, report coverage and quality warnings. Missing rain is unknown. Only Sonbesie is live. Bulk downloads require the user to visit https://weather.sun.ac.za/download/.';

function rpc_error($id, $code, $message, $status = 200, $data = null) {
    http_response_code($status);
    $error = compact('code', 'message');
    if ($data !== null) $error['data'] = $data;
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
}

function mcp_call($name, $args, $schema) {
    try {
        mcp_validate_arguments($args, $schema);
        $result = mcp_weather_result($name, $args);
        $text = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return ['structuredContent' => $result, 'content' => [['type' => 'text', 'text' => $text]], 'isError' => false];
    } catch (InvalidArgumentException | ObservationError $e) {
        return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
    }
}

function mcp_dispatch($request, &$metric) {
    $id = $request->id ?? null;
    $method = $request->method ?? null;
    if (!is_object($request) || ($request->jsonrpc ?? '') !== '2.0' || !is_string($method) ||
        (property_exists($request, 'id') && !is_string($id) && !is_int($id)) ||
        (property_exists($request, 'params') && !is_object($request->params))) {
        return rpc_error(null, -32600, 'Invalid JSON-RPC request.', 400);
    }
    $params = $request->params ?? new stdClass();
    $meta = $params->_meta ?? new stdClass();
    $version = $meta->{'io.modelcontextprotocol/protocolVersion'} ?? null;
    $header = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null;
    $modern = $version !== null || $header === MCP_MODERN;
    if ($modern) {
        $mirror = $_SERVER['HTTP_MCP_NAME'] ?? null;
        if (is_string($mirror) && preg_match('/^=\?base64\?(.+)\?=$/D', $mirror, $parts)) {
            $mirror = base64_decode($parts[1], true);
        }
        $name = $method === 'resources/read' ? ($params->uri ?? null) : ($params->name ?? null);
        if (!is_string($version) || $header !== $version || ($_SERVER['HTTP_MCP_METHOD'] ?? '') !== $method ||
            (in_array($method, ['tools/call','resources/read','prompts/get'], true) && (!is_string($name) || $name !== $mirror))) {
            return rpc_error($id, -32020, 'Missing or mismatched MCP headers.', 400);
        }
    }
    if (($modern && $version !== MCP_MODERN) || (!$modern && $header !== null && !in_array($header, MCP_LEGACY, true))) {
        return rpc_error($id, -32022, 'Unsupported protocol version.', 400,
            ['supported' => array_merge([MCP_MODERN], MCP_LEGACY), 'requested' => $version ?? $header]);
    }
    if ($modern) {
        $client = $meta->{'io.modelcontextprotocol/clientInfo'} ?? null;
        if (!is_string($client->name ?? null) || !is_string($client->version ?? null) ||
            !is_object($meta->{'io.modelcontextprotocol/clientCapabilities'} ?? null)) {
            return rpc_error($id, -32602, 'Missing clientInfo or clientCapabilities metadata.', 400);
        }
    }
    if ($id === null) {
        if (strpos($method, 'notifications/') !== 0) return rpc_error(null, -32600, 'A request ID is required.', 400);
        $metric = 'notification';
        http_response_code(202);
        return null;
    }
    $server = ['capabilities' => ['tools' => (object)[]], 'instructions' => MCP_INSTRUCTIONS];
    if ($method === 'server/discover' && $modern) {
        $result = $server + ['supportedVersions' => array_merge([MCP_MODERN], MCP_LEGACY)];
    } elseif ($method === 'initialize' && !$modern) {
        $wanted = $params->protocolVersion ?? null;
        if (!is_string($wanted)) return rpc_error($id, -32602, 'Provide protocolVersion.');
        $result = $server + ['serverInfo' => MCP_INFO, 'protocolVersion' =>
            in_array($wanted, MCP_LEGACY, true) ? $wanted : MCP_LEGACY[0]];
    } elseif ($method === 'ping') {
        $result = [];
    } elseif ($method === 'tools/list') {
        if (isset($params->cursor)) return rpc_error($id, -32602, 'All tools are on one page. Omit cursor.');
        $result = ['tools' => array_values(weather_tools())];
    } elseif ($method === 'tools/call') {
        $tools = weather_tools();
        $tool = $params->name ?? null;
        if (!is_string($tool) || !isset($tools[$tool])) return rpc_error($id, -32602, 'Unknown tool. Use tools/list.');
        if (property_exists($params, 'arguments') && !is_object($params->arguments)) {
            return rpc_error($id, -32602, 'Tool arguments must be an object.');
        }
        $metric = $tool;
        $result = mcp_call($tool, (array)($params->arguments ?? []), $tools[$tool]['inputSchema']);
    } else {
        return rpc_error($id, -32601, 'Method not found.', $modern ? 404 : 200);
    }
    if ($method !== 'tools/call') $metric = $method;
    if ($modern) {
        $result['resultType'] = 'complete';
        $result['_meta'] = ['io.modelcontextprotocol/serverInfo' => MCP_INFO];
    }
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object)$result];
}

// Seven rotating daily totals. Only fixed operation labels, counts and duration.
function mcp_metric($name, $error, $elapsed) {
    $path = runtime_file('cache', 'mcp-metrics-' . gmdate('w') . '.json');
    $handle = fopen($path, 'c+');
    if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) return;
    $day = gmdate('Y-m-d');
    $totals = json_decode(stream_get_contents($handle), true);
    if (($totals['utc'] ?? null) !== $day) $totals = ['utc' => $day];
    $stats = $totals[$name] ?? ['calls' => 0, 'errors' => 0, 'total_ms' => 0];
    $stats['calls']++;
    $stats['errors'] += (int)$error;
    $stats['total_ms'] += (int)round($elapsed * 1000);
    $totals[$name] = $stats;
    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, json_encode($totals));
    fclose($handle);
}
