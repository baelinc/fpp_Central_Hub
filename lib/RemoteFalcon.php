<?php
/**
 * Remote Falcon tab: reads and controls the "Remote Falcon" plugin (repo remote-falcon) that runs ON a Falcon Player.
 *
 * Everything goes through the player itself - its plugin settings API, the plugin's own status / health pages and
 * FPP's command API - exactly like the plugin's own page does. The Hub never talks to remotefalcon.com directly and
 * never sends the show token to the browser (it only reports whether one is set).
 */
class HubRF
{
    const PLUGIN = 'remote-falcon';
    const DEFAULT_API = 'https://remotefalcon.com/remote-falcon-plugins-api';

    private static $bools = array('interruptSchedule', 'verboseLogging', 'autoSyncMetadata', 'autoSyncPlaylist');

    /** Changes that are FPP commands registered by the plugin: key => command name. */
    private static $cmds = array(
        'restart' => 'Remote Falcon - Restart Listener',
        'stop' => 'Remote Falcon - Stop Listener',
        'purge' => 'Remote Falcon - Purge Queue/Reset Votes',
        'viewer_on' => 'Remote Falcon - Turn Viewer Control On',
        'viewer_off' => 'Remote Falcon - Turn Viewer Control Off',
        'psa_on' => 'Remote Falcon - Turn Managed PSA On',
        'psa_off' => 'Remote Falcon - Turn Managed PSA Off',
    );

    private static function url(array $d, $path)
    {
        return HubDrivers::base($d) . $path;
    }

    private static function ms(array $cfg)
    {
        return max(6000, (int) $cfg['options']['httpTimeoutMs']);
    }

    private static function get(array $cfg, array $d, $path, $ms = null)
    {
        return HubNet::http(self::url($d, $path), 'GET', null, $ms ? $ms : self::ms($cfg));
    }

    /** The plugin config file is "key = "urlencoded value"" lines. */
    public static function parseIni($body)
    {
        $out = array();
        foreach (preg_split('/\r?\n/', (string) $body) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s*"?(.*?)"?\s*$/', $line, $m)) {
                $out[$m[1]] = urldecode($m[2]);
            }
        }
        return $out;
    }

    private static function boolv($v)
    {
        return in_array(strtolower(trim((string) $v)), array('true', '1', 'yes', 'on'), true);
    }

    private static function json($res)
    {
        if (!$res || (int) $res['code'] < 200 || (int) $res['code'] >= 300) {
            return null;
        }
        $j = json_decode($res['body'], true);
        return is_array($j) ? $j : null;
    }

    private static function ago($s)
    {
        $s = (int) $s;
        if ($s < 60) {
            return $s . 's';
        }
        if ($s < 3600) {
            return floor($s / 60) . ' min';
        }
        if ($s < 86400) {
            return floor($s / 3600) . ' h';
        }
        return floor($s / 86400) . ' days';
    }

    /** Cheap, read-only snapshot of one player: is the plugin there, what are its settings, what is the listener doing. */
    public static function overview(array $cfg, array $d)
    {
        $rs = HubNet::multi(array(
            'plugins' => array('url' => self::url($d, '/api/plugin'), 'timeout_ms' => self::ms($cfg)),
            'conf' => array('url' => self::url($d, '/api/configfile/plugin.' . self::PLUGIN), 'timeout_ms' => self::ms($cfg), 'max' => 65536),
            'status' => array('url' => self::url($d, '/plugin.php?plugin=' . self::PLUGIN . '&page=status.php&nopage=1'), 'timeout_ms' => self::ms($cfg), 'max' => 65536),
            'fppd' => array('url' => self::url($d, '/api/fppd/status'), 'timeout_ms' => self::ms($cfg), 'max' => 131072),
        ), 4);
        $out = array('id' => $d['id'], 'name' => $d['name'], 'ip' => $d['ip'], 'reachable' => false, 'installed' => false);
        $any = false;
        foreach ($rs as $r) {
            $any = $any || ($r && (int) $r['code'] > 0);
        }
        if (!$any) {
            return $out;
        }
        $out['reachable'] = true;
        $list = self::json($rs['plugins']);
        $conf = (int) $rs['conf']['code'] === 200 ? self::parseIni($rs['conf']['body']) : array();
        $inList = is_array($list) && in_array(self::PLUGIN, $list, true);
        $out['installed'] = $inList || (is_array($list) ? false : count($conf) > 0);
        if (!$out['installed']) {
            return $out;
        }
        $tok = isset($conf['remoteToken']) ? $conf['remoteToken'] : '';
        $set = array(
            'remotePlaylist' => isset($conf['remotePlaylist']) ? $conf['remotePlaylist'] : '',
            'interruptSchedule' => self::boolv(isset($conf['interruptSchedule']) ? $conf['interruptSchedule'] : ''),
            'requestFetchTime' => isset($conf['requestFetchTime']) ? (float) $conf['requestFetchTime'] : 3,
            'additionalWaitTime' => isset($conf['additionalWaitTime']) ? (float) $conf['additionalWaitTime'] : 0,
            'fppStatusCheckTime' => isset($conf['fppStatusCheckTime']) ? (float) $conf['fppStatusCheckTime'] : 1,
            'pluginsApiPath' => isset($conf['pluginsApiPath']) && $conf['pluginsApiPath'] !== '' ? $conf['pluginsApiPath'] : self::DEFAULT_API,
            'verboseLogging' => self::boolv(isset($conf['verboseLogging']) ? $conf['verboseLogging'] : ''),
            'autoSyncMetadata' => self::boolv(isset($conf['autoSyncMetadata']) ? $conf['autoSyncMetadata'] : ''),
            'autoSyncPlaylist' => self::boolv(isset($conf['autoSyncPlaylist']) ? $conf['autoSyncPlaylist'] : ''),
        );
        $out['settings'] = $set;
        $out['tokenSet'] = strlen($tok) > 1;
        $out['version'] = isset($conf['pluginVersion']) ? $conf['pluginVersion'] : '';
        $out['listenerEnabled'] = !isset($conf['remoteFalconListenerEnabled']) || self::boolv($conf['remoteFalconListenerEnabled']);
        $st = self::json($rs['status']);
        $out['status'] = $st && !empty($st['ok']) && isset($st['status']) ? $st['status'] : null;
        $out['now'] = $st && isset($st['now']) ? (int) $st['now'] : time();
        $fp = self::json($rs['fppd']);
        if ($fp) {
            $pl = isset($fp['current_playlist']) && is_array($fp['current_playlist']) ? $fp['current_playlist'] : array();
            $out['fpp'] = array(
                'state' => isset($fp['status_name']) ? $fp['status_name'] : '',
                'mode' => isset($fp['mode_name']) ? $fp['mode_name'] : '',
                'playlist' => isset($pl['playlist']) ? $pl['playlist'] : '',
                'sequence' => isset($fp['current_sequence']) ? $fp['current_sequence'] : '',
                'remaining' => isset($fp['seconds_remaining']) ? (int) $fp['seconds_remaining'] : null,
            );
        }
        $out['findings'] = self::findings($out);
        return $out;
    }

    /** Plain-language problems / notes derived from the plugin's own status, [[level, text], ...]. */
    private static function findings(array $o)
    {
        $f = array();
        $s = $o['settings'];
        $st = $o['status'];
        $now = $o['now'];
        if (!$o['listenerEnabled']) {
            $f[] = array('bad', 'The listener is stopped, so viewers cannot control the show. Press Start / restart listener.');
        }
        if (!$o['tokenSet']) {
            $f[] = array('bad', 'No show token has been entered, so the plugin cannot connect to Remote Falcon.');
        }
        if ($s['remotePlaylist'] === '') {
            $f[] = array('warn', 'No remote playlist has been chosen and synced.');
        }
        if ($o['listenerEnabled'] && $o['tokenSet']) {
            if (!$st) {
                $f[] = array('warn', 'The listener has not written a status yet. It does this shortly after it starts.');
            } else {
                if (!empty($st['updatedAt']) && $now - $st['updatedAt'] > 90) {
                    $f[] = array('warn', 'The listener has not updated its status for ' . self::ago($now - $st['updatedAt']) . ' - it may have stopped. Try restart listener.');
                }
                if (empty($st['modeConfirmed'])) {
                    $f[] = array('warn', !empty($st['modeError']) ? 'Could not read the viewer control mode from Remote Falcon (' . (int) $st['modeError']['failures'] . ' attempts); using ' . (isset($st['viewerControlMode']) ? $st['viewerControlMode'] : 'jukebox') . ' until it can.' : 'Still checking the viewer control mode with Remote Falcon.');
                }
                if (!empty($st['lastFetch']['error'])) {
                    $f[] = array('warn', 'The last request/vote check could not reach Remote Falcon (' . self::ago($now - $st['lastFetch']['at']) . ' ago).');
                }
                if (isset($st['lastInsert']) && empty($st['lastInsert']['ok'])) {
                    $f[] = array('warn', 'FPP did not accept the last song it was asked to queue: "' . $st['lastInsert']['sequence'] . '". Check that the remote playlist is synced.');
                }
                if (isset($st['lastHeartbeat']) && empty($st['lastHeartbeat']['ok'])) {
                    $f[] = array('warn', 'The last heartbeat to Remote Falcon failed (' . self::ago($now - $st['lastHeartbeat']['at']) . ' ago).');
                }
                if (!empty($st['remotePlaylistWarning'])) {
                    $f[] = array('warn', preg_replace('/^WARNING - /', '', $st['remotePlaylistWarning']));
                }
            }
        }
        if ($s['pluginsApiPath'] !== self::DEFAULT_API) {
            $f[] = array('info', 'Using a custom Remote Falcon API address: ' . $s['pluginsApiPath']);
        }
        if ($s['verboseLogging']) {
            $f[] = array('info', 'Verbose logging is on - turn it off when you are done troubleshooting, the log grows quickly.');
        }
        if (!$f) {
            $f[] = array('ok', 'Everything the plugin reports looks healthy.');
        }
        return $f;
    }

    /** The heavier read-only extras: playlists, viewer pages, plugin checks, log tail. */
    public static function details(array $cfg, array $d, $withLog = true)
    {
        $reqs = array(
            'playlists' => array('url' => self::url($d, '/api/playlists'), 'timeout_ms' => self::ms($cfg), 'max' => 262144),
            'pages' => array('url' => self::url($d, '/plugin.php?plugin=' . self::PLUGIN . '&page=viewer_pages_list.php&nopage=1'), 'timeout_ms' => 15000, 'max' => 65536),
            'schedule' => array('url' => self::url($d, '/api/fppd/schedule'), 'timeout_ms' => self::ms($cfg), 'max' => 524288),
            'conf' => array('url' => self::url($d, '/api/configfile/plugin.' . self::PLUGIN), 'timeout_ms' => self::ms($cfg), 'max' => 65536),
        );
        if ($withLog) {
            $reqs['log'] = array('url' => self::url($d, '/api/file/Logs/plugin-remote-falcon.log?tail=60'), 'timeout_ms' => self::ms($cfg), 'max' => 65536);
        }
        $rs = HubNet::multi($reqs, 5);
        $pl = self::json($rs['playlists']);
        $pg = self::json($rs['pages']);
        $conf = (int) $rs['conf']['code'] === 200 ? self::parseIni($rs['conf']['body']) : array();
        $remote = isset($conf['remotePlaylist']) ? $conf['remotePlaylist'] : '';
        $checks = array();
        if ($remote !== '') {
            $rp = HubNet::http(self::url($d, '/api/playlist/' . rawurlencode($remote)), 'GET', null, self::ms($cfg));
            $rj = self::json($rp);
            if ($rp && (int) $rp['code'] === 404 || ($rp && (int) $rp['code'] >= 400)) {
                $checks[] = array('warn', 'The remote playlist "' . $remote . '" does not exist on this player.');
            } elseif ($rj && (!empty($rj['leadIn']) || !empty($rj['leadOut']))) {
                $checks[] = array('warn', 'The remote playlist should not contain lead-in or lead-out items.');
            }
            $sj = self::json($rs['schedule']);
            if ($sj && isset($sj['schedule']['entries']) && is_array($sj['schedule']['entries'])) {
                foreach ($sj['schedule']['entries'] as $e) {
                    if (isset($e['playlist']) && $e['playlist'] === $remote) {
                        $checks[] = array('warn', 'The remote playlist should not be part of any schedule.');
                        break;
                    }
                }
            }
        }
        if (!$checks) {
            $checks[] = array('ok', 'The plugin checks found no issues with the remote playlist or schedule.');
        }
        return array(
            'playlists' => is_array($pl) ? array_values(array_filter($pl, 'is_string')) : array(),
            'pages' => is_array($pg) ? array_values(array_filter($pg, 'is_string')) : array(),
            'checks' => $checks,
            'log' => $withLog && (int) $rs['log']['code'] === 200 ? substr((string) $rs['log']['body'], -12000) : '',
        );
    }

    /**
     * Make a change. Returns array(ok, message, data).
     * $what: set | cmd | page | sync | health | updates
     */
    public static function change(array $cfg, array $d, $what, array $in)
    {
        if ($what === 'set') {
            return self::setSetting($cfg, $d, isset($in['key']) ? (string) $in['key'] : '', isset($in['value']) ? $in['value'] : '', !isset($in['restart']) || !empty($in['restart']));
        }
        if ($what === 'cmd') {
            $key = isset($in['name']) ? (string) $in['name'] : '';
            if (!isset(self::$cmds[$key])) {
                return array(false, 'Unknown action', null);
            }
            return self::command($cfg, $d, self::$cmds[$key], array());
        }
        if ($what === 'page') {
            $name = isset($in['name']) ? trim((string) $in['name']) : '';
            $det = self::details($cfg, $d, false);
            if ($name === '' || !in_array($name, $det['pages'], true)) {
                return array(false, 'That viewer page is not in your Remote Falcon list', null);
            }
            return self::command($cfg, $d, 'Remote Falcon - Set Active Viewer Page', array($name));
        }
        if ($what === 'sync') {
            return self::sync($cfg, $d, isset($in['playlist']) ? trim((string) $in['playlist']) : '', !empty($in['metadata']));
        }
        if ($what === 'health') {
            $r = HubNet::http(self::url($d, '/plugin.php?plugin=' . self::PLUGIN . '&page=health_check.php&nopage=1'), 'GET', null, 15000);
            $j = self::json($r);
            if (!$j) {
                return array(false, 'The player did not answer the connection test', null);
            }
            return array(!empty($j['ok']), !empty($j['ok']) ? 'Connected to Remote Falcon (' . (int) $j['latencyMs'] . ' ms)' : 'Cannot reach Remote Falcon' . (isset($j['error']) ? ' (' . $j['error'] . ')' : ''), $j);
        }
        if ($what === 'updates') {
            $r = HubNet::http(self::url($d, '/api/plugin/' . self::PLUGIN . '/updates'), 'POST', '{}', 20000, array('Content-Type: application/json'));
            $j = self::json($r);
            $avail = $j && isset($j['updatesAvailable']) && (int) $j['updatesAvailable'] === 1;
            return array($j !== null, $j === null ? 'Could not check for plugin updates' : ($avail ? 'A Remote Falcon plugin update is available - install it from FPP > Plugin Manager' : 'The Remote Falcon plugin is up to date'), array('available' => $avail));
        }
        return array(false, 'Unknown action', null);
    }

    /** POST /api/command with a JSON body - the command names contain "/" (Purge Queue/Reset Votes), which a URL path cannot carry reliably. */
    private static function command(array $cfg, array $d, $name, array $args)
    {
        $r = HubNet::http(self::url($d, '/api/command'), 'POST', json_encode(array('command' => $name, 'args' => array_values($args))), 20000, array('Content-Type: application/json'));
        $ok = $r && (int) $r['code'] >= 200 && (int) $r['code'] < 300;
        return array($ok, $ok ? 'Done' : 'The player did not accept the command (' . ($r ? (int) $r['code'] : 'no answer') . ')', null);
    }

    private static function setSetting(array $cfg, array $d, $key, $value, $restart)
    {
        $allowed = array_merge(self::$bools, array('requestFetchTime', 'additionalWaitTime', 'fppStatusCheckTime', 'pluginsApiPath', 'remoteToken'));
        if (!in_array($key, $allowed, true)) {
            return array(false, 'That setting cannot be changed from the Hub', null);
        }
        if (in_array($key, self::$bools, true)) {
            $value = ($value === true || $value === 'true' || $value === 1 || $value === '1') ? 'true' : 'false';
        } elseif ($key === 'requestFetchTime') {
            $v = (int) $value;
            if ($v < 1 || $v > 5) {
                return array(false, 'Request/vote fetch time must be 1 to 5 seconds', null);
            }
            $value = (string) $v;
        } elseif ($key === 'additionalWaitTime') {
            $v = (int) $value;
            if ($v < 0 || $v > 5) {
                return array(false, 'Additional wait time must be 0 to 5 seconds', null);
            }
            $value = (string) $v;
        } elseif ($key === 'fppStatusCheckTime') {
            $v = round((float) $value, 1);
            $cur = self::overview($cfg, $d);
            $max = isset($cur['settings']['requestFetchTime']) ? $cur['settings']['requestFetchTime'] : 3;
            if ($v < 0.5 || $v > $max) {
                return array(false, 'FPP status check time must be between 0.5 and your request/vote fetch time (' . $max . ' s)', null);
            }
            $value = (string) $v;
        } elseif ($key === 'pluginsApiPath') {
            $value = trim((string) $value);
            if (!preg_match('#^https?://[^\s]+$#i', $value)) {
                return array(false, 'The API address must start with http:// or https://', null);
            }
        } elseif ($key === 'remoteToken') {
            $value = trim((string) $value);
            if (strlen($value) < 8 || preg_match('/\s/', $value)) {
                return array(false, 'That does not look like a Remote Falcon show token', null);
            }
        }
        $r = HubNet::http(self::url($d, '/api/plugin/' . self::PLUGIN . '/settings/' . rawurlencode($key)), 'POST', (string) $value, self::ms($cfg), array('Content-Type: application/text'));
        if (!$r || (int) $r['code'] < 200 || (int) $r['code'] >= 300) {
            return array(false, 'The player did not accept the setting (' . ($r ? (int) $r['code'] : 'no answer') . ')', null);
        }
        $msg = 'Saved';
        if ($restart) {
            list($ok2, ) = self::command($cfg, $d, self::$cmds['restart'], array());
            $msg .= $ok2 ? ' - listener restarted' : ' - but the listener could not be restarted, press restart';
        }
        return array(true, $msg, null);
    }

    private static function sync(array $cfg, array $d, $playlist, $metadata)
    {
        if ($playlist === '') {
            return array(false, 'Choose a playlist to sync first', null);
        }
        $det = self::details($cfg, $d, false);
        if (!in_array($playlist, $det['playlists'], true)) {
            return array(false, 'That playlist does not exist on this player', null);
        }
        $r = HubNet::http(self::url($d, '/plugin.php?plugin=' . self::PLUGIN . '&page=sync_playlists.php&nopage=1'), 'POST', json_encode(array('playlistName' => $playlist, 'syncMetadata' => (bool) $metadata)), 150000, array('Content-Type: application/text'));
        if (!$r || (int) $r['code'] !== 200) {
            $why = 'Error syncing the playlist';
            $j = $r ? json_decode($r['body'], true) : null;
            $map = array('too_many_items' => 'Cannot sync more than 500 items', 'empty_playlist' => 'The playlist is empty', 'playlist_fetch_failed' => 'Unable to load the playlist', 'invalid_payload' => 'Choose a playlist to sync first');
            if (is_array($j) && isset($j['error']) && isset($map[$j['error']])) {
                $why = $map[$j['error']];
            }
            return array(false, $why, null);
        }
        $s = HubNet::http(self::url($d, '/api/plugin/' . self::PLUGIN . '/settings/remotePlaylist'), 'POST', $playlist, self::ms($cfg), array('Content-Type: application/text'));
        $ok = $s && (int) $s['code'] >= 200 && (int) $s['code'] < 300;
        if ($ok) {
            self::command($cfg, $d, self::$cmds['restart'], array());
        }
        return array($ok, $ok ? 'Synced "' . $playlist . '" with Remote Falcon and set it as the remote playlist' : 'Synced, but the player did not save it as the remote playlist', null);
    }
}
