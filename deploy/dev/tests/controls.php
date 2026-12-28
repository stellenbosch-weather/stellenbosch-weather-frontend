<?php
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__, 3) . '/public/api/download/utils.php';

function check_result($condition) {
    if (!$condition) throw new RuntimeException('Unexpected test result');
}

function expect_invalid($operation) {
    try {
        $operation();
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new RuntimeException('Expected validation error');
}

$common = ['agree' => 'yes', 'email' => 'test@example.com'];
foreach (ARCHIVES as $id => $name) {
    $request = $common + ['file' => $id];
    check_result(download_request(json_encode($request)) === $request);
}
foreach ([
    [], ['file' => []], ['file' => 'unknown'], ['start' => true, 'end' => 10],
    ['start' => 2, 'end' => 1],
    ['file' => 'dc', 'start' => 1, 'end' => 2], ['email' => [], 'file' => 'mr'],
    ['agree' => 'no', 'file' => 'ee']
] as $invalid) {
    expect_invalid(function () use ($common, $invalid) {
        download_request(json_encode($invalid + $common));
    });
}
expect_invalid(function () { runtime_path('other'); });
$range = reading_range(['start' => '0', 'end' => 800 * 86400]);
check_result($range[0]->getTimestamp() === 0);
check_result(download_request(json_encode($common + ['start' => 0, 'end' => 800 * 86400]))['end'] === 800 * 86400);
$stream = fopen('php://memory', 'w+');
write_csv_row($stream, [-2.75, '-4.0', ' =text', '@name', null]);
rewind($stream);
check_result(fgetcsv($stream) === ['-2.75', '-4.0', "' =text", "'@name", '']);
echo "Validation and CSV checks passed.\n";
