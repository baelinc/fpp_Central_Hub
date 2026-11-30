<?php
// Local test (no devices needed): php tests/plugsched_test.php
putenv('HUB_DATA_DIR=/tmp/hd_plugsched');
@mkdir('/tmp/hd_plugsched');
foreach (glob('/tmp/hd_plugsched/*') as $f) { @unlink($f); }
require __DIR__ . '/../lib/Monitor.php';
date_default_timezone_set('America/Chicago');
$fail = 0;
function check($label, $ok) { global $fail; echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n"; if (!$ok) { $fail++; } }
function titles($N) { return array_map(function ($o) { return $o['title']; }, $N['out']); }

$day = strtotime('2026-12-05 12:00:00'); // a Saturday
$sched = array(array('days' => range(0, 6), 'on' => '17:00', 'off' => '23:00', 'enforce' => false));
$cfg = array(
    'notify' => array('enabled' => true, 'channels' => array(array('type' => 'ntfy', 'enabled' => true)), 'delayMin' => 3, 'repeatMin' => 0),
    'devices' => array(
        array('id' => 'p1', 'kind' => 'plug', 'name' => 'Yard plug', 'ip' => '10.0.0.5', 'schedules' => $sched),
        array('id' => 'c1', 'kind' => 'controller', 'name' => 'Roof controller', 'ip' => '10.0.0.9', 'linkedPlug' => array('id' => 'p1', 'outlet' => '*')),
    ),
);
function sts($plugState, $ctrlOnline = true) { return array('p1' => array('online' => true, 'detail' => array('state' => $plugState)), 'c1' => array('online' => $ctrlOnline, 'since' => 0, 'detail' => array())); }

echo "Plug stays off after its 5:00 pm turn-on\n";
$N = array();
$t = strtotime('2026-12-05 16:59:00');
HubNotify::process($cfg, sts('off'), $N, $t);                   check('before the window: nothing', !titles($N));
HubNotify::process($cfg, sts('off', false), $N, $t + 90);       check('1.5 min after 5:00: still waiting', !titles($N));
HubNotify::process($cfg, sts('off', false), $N, $t + 300); check('after grace: "did not turn on" alert', in_array('Yard plug did not turn on', titles($N), true));
check('urgent', $N['out'][0]['urgent'] === true);
check('names the device it powers', strpos($N['out'][0]['body'], 'Roof controller') !== false);
check('says 5:00 pm', strpos($N['out'][0]['body'], '5:00 pm') !== false);
check('no second "has no power" alert for the controller', count(titles($N)) === 1);
HubNotify::process($cfg, sts('off', false), $N, $t + 900);      check('does not repeat', count($N['out']) === 1);
HubNotify::process($cfg, sts('on'), $N, $t + 960);              check('recovery message when it turns on', in_array('Yard plug is back on schedule', titles($N), true));

echo "Plug stays on after its 11:00 pm turn-off\n";
$N = array();
$t = strtotime('2026-12-05 22:59:00');
HubNotify::process($cfg, sts('on'), $N, $t);                     check('inside window: nothing', !titles($N));
HubNotify::process($cfg, sts('on'), $N, $t + 100);               check('just after 11:00: waiting', !titles($N));
HubNotify::process($cfg, sts('on'), $N, $t + 400);          check('"did not turn off" alert', in_array('Yard plug did not turn off', titles($N), true));
check('not urgent (can wait for quiet hours)', $N['out'][0]['urgent'] === false);
check('says 11:00 pm', strpos($N['out'][0]['body'], '11:00 pm') !== false);
check('mentions not enforced', strpos($N['out'][0]['body'], 'not enforced') !== false);

echo "Switched by hand after the schedule edge: no alert\n";
$N = array();
$t = strtotime('2026-12-05 22:59:00');
HubNotify::process($cfg, sts('on'), $N, $t);
HubNotify::process($cfg, sts('on'), $N, $t + 61);   // edge noticed
HubStore::mutateState(function (&$s) use ($t) { $s['manual']['p1'] = $t + 100; });
HubNotify::process($cfg, sts('on'), $N, $t + 400);  check('manual on after hours is left alone', !titles($N));

echo "Plug unreachable: no schedule alert (offline alert covers it)\n";
$N = array();
$st = sts('off'); $st['p1']['online'] = false; unset($st['p1']['detail']);
HubNotify::process($cfg, $st, $N, strtotime('2026-12-05 17:30:00'));
check('no "did not turn on"', !in_array('Yard plug did not turn on', titles($N), true));

echo "Event switched off in settings\n";
$cfg2 = $cfg; $cfg2['notify']['events'] = array('plugsched' => false);
$N = array(); $t = strtotime('2026-12-05 17:00:00');
HubNotify::process($cfg2, sts('off', false), $N, $t); HubNotify::process($cfg2, sts('off', false), $N, $t + 400);
check('no plug alert', !in_array('Yard plug did not turn on', titles($N), true));
check('device "no power" alert is used instead', in_array('Roof controller has no power', titles($N), true));

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit($fail ? 1 : 0);
