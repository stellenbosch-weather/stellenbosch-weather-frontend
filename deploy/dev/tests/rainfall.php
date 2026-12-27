<?php
require_once __DIR__ . '/../../../app/rainfall.php';
date_default_timezone_set('Africa/Johannesburg');
$start = strtotime('2028-02-01');
$end = strtotime('2028-03-01');
function sample($time, $counter, $rain=0) {
    return ['TimeStamp'=>date('Y-m-d H:i:s', $time), 'Rain_1_Tot'=>$rain, 'Rain_1_Accumulated'=>$counter];
}
function check_rain($daily, $minutes, $closed, $method, $value) {
    global $start, $end;
    $result = rain_month($start, $end, $daily, $minutes, $closed);
    if ($result['method'] !== $method || $result['value'] !== $value ||
        $result['complete'] !== ($method !== 'partial')) throw new RuntimeException(json_encode($result));
}
$daily = [];
for ($t=$start+86400; $t<=$end; $t+=86400) $daily[date('Y-m-d H:i:s',$t)] = 0;
check_rain($daily, [], true, 'daily', 0.0);
array_pop($daily);
$counter = [sample($start,12), sample($start+7200,14,2), sample($end,17)];
check_rain([], $counter, true, 'counter', 5.0);
check_rain([], $counter, false, 'partial', 2.0);
check_rain([], array_slice($counter,1), true, 'partial', 2.0);
check_rain([], [sample($start,12), sample($start+3600,0), sample($end,17)], true, 'partial', 0.0);
check_rain($daily, [], true, 'partial', 0.0);
$minutes = [];
for ($i=1439; $i>=0; $i--) $minutes[] = sample($end-60*$i, null, $i===0 ? 1.2 : 0);
check_rain($daily, $minutes, true, 'intervals', 1.2);
echo "Rain logger coverage checks passed.\n";
