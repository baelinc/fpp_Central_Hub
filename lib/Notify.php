<?php
/**
 * FPP Central Hub - phone notifications.
 * Channels (ntfy, Pushover, Telegram, Discord, Slack, generic webhook, e-mail, Twilio SMS) + the alert engine
 * the background monitor calls every tick. Settings live in $cfg['notify'].
 */
class HubNotify
{
    /** Field schema + setup instructions per channel type (drives the settings page). secret=true values are never sent back to the browser. */
    public static function types()
    {
        $f = function ($k, $l, $o = array()) {
            return array_merge(array('k' => $k, 'l' => $l, 'type' => 'text', 'secret' => false, 'ph' => ''), $o);
        };
        $types = array(
            'ntfy' => array('label' => 'ntfy (free push app) - easiest', 'help' => 'Free, no account needed. You install an app and "subscribe" to a private topic name; the Hub sends to that topic.',
                'steps' => array(
                    'Install the free ntfy app on your phone (Android or iPhone) - the page below has the store links.',
                    'Open the app, tap +, choose "Subscribe to topic", type the topic name shown in the Topic box below (a random one is filled in for you) and keep the default server ntfy.sh.',
                    'Leave Server as https://ntfy.sh (it ends in .sh - ntfy.com is a different, unrelated website). If you get a certificate error you can use http://ntfy.sh instead, but then the alert text travels unencrypted.',
                    'Back here press "Send test". Your phone should buzz within a few seconds.',
                    'Treat the topic name like a password: anyone who knows it can read your alerts. Do not share it.',
                ),
                'links' => array(array('ntfy.sh home page', 'https://ntfy.sh'), array('Phone app downloads (Android / iPhone)', 'https://docs.ntfy.sh/subscribe/phone/'), array('Run your own server (optional)', 'https://docs.ntfy.sh/install/')),
                'fields' => array(
                    $f('server', 'Server', array('ph' => 'https://ntfy.sh')),
                    $f('topic', 'Topic', array('ph' => 'fpp-hub-4f9c2a7e1b')),
                    $f('token', 'Access token (only for protected topics)', array('type' => 'password', 'secret' => true)),
                )),
            'pushover' => array('label' => 'Pushover (paid app, very reliable)', 'help' => 'Pushover is a paid phone app (free trial, then a one-time purchase per phone type). Urgent alerts are sent at high priority.',
                'steps' => array(
                    'Create a free account at pushover.net/signup and install the Pushover app on your phone, then log in.',
                    'Your "User Key" is shown at the top right of your Pushover dashboard - paste it into User key below.',
                    'Log in, then open "Create an Application/API Token" (link below), name it "FPP Central Hub", accept the terms and create it. Paste the "API Token/Key" into Application API token below.',
                    'Press "Send test".',
                ),
                'links' => array(array('Create a Pushover account', 'https://pushover.net/signup'), array('Create an application token', 'https://pushover.net/apps/build'), array('Pushover home / your user key', 'https://pushover.net')),
                'fields' => array(
                    $f('user', 'User key', array('type' => 'password', 'secret' => true)),
                    $f('token', 'Application API token', array('type' => 'password', 'secret' => true)),
                    $f('device', 'Device name (optional - blank = all your devices)'),
                )),
            'telegram' => array('label' => 'Telegram bot (free)', 'help' => 'Free. You make your own private bot in Telegram; the Hub messages you through it.',
                'steps' => array(
                    'Install Telegram on your phone and sign in (free account).',
                    'In Telegram open the BotFather chat (link below), send /newbot, give it a name and a username ending in "bot". BotFather replies with a bot token - paste it into Bot token below.',
                    'Open a chat with your new bot (search for its username), press Start and send it any message such as "hi".',
                    'Find your chat id: in a web browser open https://api.telegram.org/bot<YOUR TOKEN>/getUpdates (put your token in place of <YOUR TOKEN>) and look for "chat":{"id": 123456789. Paste that number into Chat id. (Group chats have a negative number.)',
                    'Press "Send test".',
                ),
                'links' => array(array('Open BotFather', 'https://t.me/BotFather'), array('Telegram bot basics', 'https://core.telegram.org/bots/features#botfather'), array('Get Telegram', 'https://telegram.org')),
                'fields' => array(
                    $f('token', 'Bot token', array('type' => 'password', 'secret' => true)),
                    $f('chat', 'Chat id', array('ph' => '123456789')),
                )),
            'discord' => array('label' => 'Discord channel (free)', 'help' => 'Free. Posts alerts into a Discord channel; the Discord phone app notifies you. Good for sharing alerts with a team.',
                'steps' => array(
                    'You need a Discord account and a server you manage (you can create a free server in the Discord app: + > Create My Own).',
                    'Open the server settings > Integrations > Webhooks > New Webhook (or channel settings > Integrations > Webhooks).',
                    'Pick the channel to post in, name it "FPP Central Hub", then press "Copy Webhook URL".',
                    'Paste the URL into Webhook URL below and press "Send test".',
                    'Install the Discord phone app and keep notifications on for that channel.',
                ),
                'links' => array(array('Discord: intro to webhooks', 'https://support.discord.com/hc/en-us/articles/228383668-Intro-to-Webhooks'), array('Get Discord', 'https://discord.com/download')),
                'fields' => array(
                    $f('url', 'Webhook URL', array('type' => 'password', 'secret' => true, 'ph' => 'https://discord.com/api/webhooks/...')),
                )),
            'slack' => array('label' => 'Slack channel (free)', 'help' => 'Free. Posts alerts into a Slack channel; the Slack phone app notifies you.',
                'steps' => array(
                    'You need a Slack workspace (free at slack.com/get-started) and its phone app.',
                    'Go to api.slack.com/apps (link below), choose "Create New App" > "From scratch", name it "FPP Central Hub" and pick your workspace.',
                    'In the app\'s menu choose "Incoming Webhooks", switch it On, then "Add New Webhook to Workspace" and pick the channel for alerts.',
                    'Copy the Webhook URL it shows (starts with https://hooks.slack.com/services/), paste it below and press "Send test".',
                ),
                'links' => array(array('Slack: sending messages with webhooks', 'https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks/'), array('Create a Slack app', 'https://api.slack.com/apps'), array('Create a free Slack workspace', 'https://slack.com/get-started')),
                'fields' => array(
                    $f('url', 'Incoming webhook URL', array('type' => 'password', 'secret' => true, 'ph' => 'https://hooks.slack.com/services/...')),
                )),
            'webhook' => array('label' => 'Custom webhook (JSON) - for Home Assistant, Make, Zapier...', 'help' => 'For people who already use an automation tool. The Hub sends an HTTP POST with JSON to a URL you give it.',
                'steps' => array(
                    'In your automation tool create a "webhook" trigger and copy its URL (Home Assistant: an automation with a Webhook trigger; Make: "Custom webhook"; Zapier: "Webhooks by Zapier - Catch Hook").',
                    'Paste the URL below. If the service needs a header such as "Bearer abc123", put it in Authorization header.',
                    'The Hub sends: {"title", "message", "level", "urgent", "device", "time", "url"}. Press "Send test" to see it arrive, then build your action (push, light, siren...) from it.',
                ),
                'links' => array(array('Home Assistant webhooks', 'https://www.home-assistant.io/docs/automation/trigger/#webhook-trigger'), array('Make', 'https://www.make.com'), array('Zapier', 'https://zapier.com')),
                'fields' => array(
                    $f('url', 'URL', array('type' => 'password', 'secret' => true, 'ph' => 'https://example.com/hook')),
                    $f('auth', 'Authorization header (optional)', array('type' => 'password', 'secret' => true, 'ph' => 'Bearer abc123')),
                )),
            'email' => array('label' => 'E-mail (SMTP)', 'help' => 'The Hub logs in to your mail provider and e-mails you. Your phone\'s mail app shows the alert. Most providers need an "app password" instead of your normal password.',
                'steps' => array(
                    'Gmail: turn on 2-Step Verification for your Google account, then create an app password (link below) and use it as Password. Server smtp.gmail.com, port 587, STARTTLS, username = your full Gmail address.',
                    'Yahoo: create an app password in Account security (link below). Server smtp.mail.yahoo.com, port 465 with SSL/TLS (or 587 with STARTTLS), username = your Yahoo address.',
                    'Outlook.com / Microsoft 365: server smtp-mail.outlook.com (smtp.office365.com for 365), port 587, STARTTLS. Microsoft is restricting simple password sign-in, so if this fails use Gmail or another provider.',
                    'Other providers: look up "<your provider> SMTP settings" - you need the server, port, and whether it uses STARTTLS or SSL.',
                    'From address = your address, Send to = where you want alerts (you can list several, separated by commas). Press "Send test", and make sure your phone\'s mail app has notifications on.',
                    'Texts by e-mail ("carrier gateways" such as number@carrier-domain) have been shut down by some carriers and may not work for you; use ntfy or the SMS option for reliable texts.',
                ),
                'links' => array(array('Google app passwords', 'https://myaccount.google.com/apppasswords'), array('Yahoo account security (app passwords)', 'https://login.yahoo.com/account/security'), array('Gmail SMTP settings', 'https://support.google.com/a/answer/176600')),
                'fields' => array(
                    $f('host', 'SMTP server', array('ph' => 'smtp.gmail.com')),
                    $f('port', 'Port', array('type' => 'number', 'ph' => '587')),
                    $f('secure', 'Security', array('type' => 'select', 'options' => array('tls' => 'STARTTLS (usually port 587)', 'ssl' => 'SSL/TLS (usually port 465)', 'none' => 'None (port 25)'))),
                    $f('user', 'Username'),
                    $f('pass', 'Password', array('type' => 'password', 'secret' => true)),
                    $f('from', 'From address', array('ph' => 'hub@example.com')),
                    $f('to', 'Send to (comma separated)', array('ph' => 'you@example.com')),
                )),
            'sms' => array('label' => 'SMS text message (Twilio, paid)', 'help' => 'Real text messages through Twilio. Twilio charges a small amount per message plus a monthly fee for the phone number.',
                'steps' => array(
                    'Create an account at twilio.com/try-twilio (link below) and verify your own mobile number when asked.',
                    'Open the Twilio Console (link below): your Account SID and Auth Token are on the main page. Paste them below.',
                    'Get a Twilio phone number (the trial gives you one; it is under Phone Numbers in the console). Put it in From using international format, e.g. +15550001111.',
                    'Put your own mobile number in To, also international format, e.g. +15551234567.',
                    'Press "Send test". Trial accounts can only text numbers you have verified. For ongoing US texting Twilio may ask you to complete a registration - see Twilio\'s own help.',
                ),
                'links' => array(array('Sign up for Twilio', 'https://www.twilio.com/try-twilio'), array('Twilio Console (SID and token)', 'https://console.twilio.com'), array('Twilio SMS help', 'https://www.twilio.com/docs/messaging')),
                'fields' => array(
                    $f('sid', 'Account SID'),
                    $f('token', 'Auth token', array('type' => 'password', 'secret' => true)),
                    $f('from', 'From (your Twilio number)', array('ph' => '+15550001111')),
                    $f('to', 'To (your phone)', array('ph' => '+15551234567')),
                )),
        );
        $skip = array('k' => 'insecure', 'l' => 'Skip the security-certificate check (only if you get a "certificate" error you cannot fix - less secure)', 'type' => 'checkbox', 'secret' => false, 'ph' => '');
        foreach ($types as $k => $t) {
            $types[$k]['fields'][] = $skip;
        }
        return $types;
    }

    public static function defaults()
    {
        return array(
            'enabled' => false,
            'channels' => array(),
            'delayMin' => 3,
            'repeatMin' => 0,
            'tempC' => 75,
            'events' => array('offline' => true, 'online' => true, 'fppd' => true, 'noshow' => true, 'plugsched' => true, 'watchdog' => true, 'recovered' => true, 'temp' => true, 'sensor' => true),
            'quiet' => array('enabled' => false, 'start' => '22:00', 'end' => '07:00', 'urgent' => true),
            'muted' => array(),
            'link' => '',
        );
    }

    public static function conf(array $cfg)
    {
        $d = self::defaults();
        $n = isset($cfg['notify']) && is_array($cfg['notify']) ? $cfg['notify'] : array();
        $n = array_replace($d, $n);
        $n['events'] = array_replace($d['events'], is_array($n['events']) ? $n['events'] : array());
        $n['quiet'] = array_replace($d['quiet'], is_array($n['quiet']) ? $n['quiet'] : array());
        foreach (array('channels', 'muted') as $k) {
            if (!is_array($n[$k])) {
                $n[$k] = array();
            }
        }
        return $n;
    }

    public static function active(array $cfg)
    {
        $n = self::conf($cfg);
        if (!$n['enabled']) {
            return false;
        }
        foreach ($n['channels'] as $c) {
            if (!empty($c['enabled'])) {
                return true;
            }
        }
        return false;
    }

    /** Copy of the settings safe to show in the browser: secret values removed, "secretSet" lists which were filled in. */
    public static function publicConf(array $cfg)
    {
        $n = self::conf($cfg);
        $types = self::types();
        foreach ($n['channels'] as $i => $c) {
            $set = array();
            if (isset($types[$c['type']])) {
                foreach ($types[$c['type']]['fields'] as $f) {
                    if ($f['secret']) {
                        if (!empty($c['cfg'][$f['k']])) {
                            $set[] = $f['k'];
                        }
                        unset($n['channels'][$i]['cfg'][$f['k']]);
                    }
                }
            }
            $n['channels'][$i]['secretSet'] = $set;
        }
        return $n;
    }

    /** Validate + merge settings from the browser. Blank secret fields keep the stored value. */
    public static function merge(array $old, array $in)
    {
        $o = self::conf(array('notify' => $old));
        $types = self::types();
        $n = self::defaults();
        $n['enabled'] = !empty($in['enabled']);
        $n['delayMin'] = max(0, min(120, (int) (isset($in['delayMin']) ? $in['delayMin'] : $n['delayMin'])));
        $n['repeatMin'] = max(0, min(1440, (int) (isset($in['repeatMin']) ? $in['repeatMin'] : 0)));
        $n['tempC'] = max(30, min(120, (int) (isset($in['tempC']) ? $in['tempC'] : $n['tempC'])));
        foreach (array_keys($n['events']) as $k) {
            $n['events'][$k] = !empty($in['events'][$k]);
        }
        $q = isset($in['quiet']) && is_array($in['quiet']) ? $in['quiet'] : array();
        $tm = function ($v, $def) {
            return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $def;
        };
        $n['quiet'] = array('enabled' => !empty($q['enabled']), 'start' => $tm(isset($q['start']) ? $q['start'] : '', '22:00'), 'end' => $tm(isset($q['end']) ? $q['end'] : '', '07:00'), 'urgent' => !empty($q['urgent']));
        $n['muted'] = isset($in['muted']) && is_array($in['muted']) ? array_values(array_filter(array_map('strval', $in['muted']))) : array();
        $n['link'] = isset($in['link']) && is_string($in['link']) && preg_match('#^https?://#', $in['link']) ? substr($in['link'], 0, 300) : $o['link'];
        $oldById = array();
        foreach ($o['channels'] as $c) {
            $oldById[$c['id']] = $c;
        }
        foreach ((isset($in['channels']) && is_array($in['channels']) ? $in['channels'] : array()) as $c) {
            if (!is_array($c) || empty($c['type']) || !isset($types[$c['type']])) {
                continue;
            }
            $id = !empty($c['id']) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $c['id']) ? $c['id'] : 'c' . substr(md5(uniqid('', true)), 0, 8);
            $vals = array();
            foreach ($types[$c['type']]['fields'] as $f) {
                $v = isset($c['cfg'][$f['k']]) ? trim((string) $c['cfg'][$f['k']]) : '';
                if ($v === '' && $f['secret'] && isset($oldById[$id]['cfg'][$f['k']]) && $oldById[$id]['type'] === $c['type']) {
                    $v = $oldById[$id]['cfg'][$f['k']];
                }
                $vals[$f['k']] = substr($v, 0, 500);
            }
            $n['channels'][] = array('id' => $id, 'type' => $c['type'], 'name' => substr(trim((string) (isset($c['name']) ? $c['name'] : '')) ?: $types[$c['type']]['label'], 0, 60), 'enabled' => !empty($c['enabled']), 'cfg' => $vals);
        }
        return $n;
    }

    // ------------------------------------------------------------------ sending

    private static $insecure = false;

    /** First readable system CA bundle (FPP's PHP is sometimes not pointed at one). */
    private static function caFile()
    {
        foreach (array('/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/cert.pem', '/usr/local/share/certs/ca-root-nss.crt', '/etc/ssl/ca-bundle.pem') as $f) {
            if (is_readable($f) && filesize($f) > 1000) {
                return $f;
            }
        }
        return '';
    }

    private static function certHelp($msg)
    {
        if (!preg_match('/certificate|SSL|TLS|issuer/i', $msg)) {
            return $msg;
        }
        return $msg . ' - this FPP cannot verify the service\'s security certificate (its list of trusted certificates is old or missing, or its clock is wrong). Fix: open an SSH session to this FPP and run "sudo apt-get update && sudo apt-get install --reinstall ca-certificates" (and check the date with "date"), then try again. If that is not possible, tick "Skip the security-certificate check" on this channel.';
    }

    private static function req($method, $url, $headers = array(), $body = null, $userpwd = null)
    {
        if (!function_exists('curl_init')) {
            return array(0, '', 'PHP curl is not available');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false));
        if (self::$insecure) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        } elseif (($ca = self::caFile()) !== '' && (!ini_get('curl.cainfo') || !is_readable(ini_get('curl.cainfo')))) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if ($userpwd) {
            curl_setopt($ch, CURLOPT_USERPWD, $userpwd);
        }
        $out = curl_exec($ch);
        $err = $out === false ? self::certHelp(curl_error($ch)) : '';
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return array($code, (string) $out, $err);
    }

    private static function res($r, $what)
    {
        list($code, $body, $err) = $r;
        if ($err !== '') {
            return array(false, $what . ': ' . $err);
        }
        if ($code >= 200 && $code < 300) {
            return array(true, 'sent');
        }
        $m = json_decode($body, true);
        $detail = is_array($m) ? (isset($m['error']) ? (is_array($m['error']) ? json_encode($m['error']) : $m['error']) : (isset($m['description']) ? $m['description'] : (isset($m['message']) ? $m['message'] : ''))) : substr(trim(strip_tags($body)), 0, 120);
        return array(false, $what . ' answered HTTP ' . $code . ($detail ? ': ' . $detail : ''));
    }

    /** Send one message through one channel. $m = title, body, level (info|ok|warn|bad), urgent, url. Returns array(ok, text). */
    public static function send(array $ch, array $m)
    {
        $c = isset($ch['cfg']) && is_array($ch['cfg']) ? $ch['cfg'] : array();
        $title = isset($m['title']) ? $m['title'] : 'FPP Central Hub';
        $body = isset($m['body']) ? $m['body'] : '';
        $urgent = !empty($m['urgent']);
        $url = isset($m['url']) ? $m['url'] : '';
        $level = isset($m['level']) ? $m['level'] : 'info';
        self::$insecure = !empty($c['insecure']);
        try {
            switch ($ch['type']) {
                case 'ntfy':
                    $srv = rtrim(trim(isset($c['server']) ? $c['server'] : '') ?: 'https://ntfy.sh', '/');
                    $topic = trim(isset($c['topic']) ? $c['topic'] : '');
                    if ($topic === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $topic)) {
                        return array(false, 'Enter a topic name (letters, numbers, - and _ only)');
                    }
                    $h = array('Title: ' . preg_replace('/[^\x20-\x7E]/', '', $title) ?: 'FPP Central Hub', 'Priority: ' . ($urgent ? '5' : ($level === 'warn' || $level === 'bad' ? '4' : '3')), 'Tags: ' . ($level === 'ok' ? 'white_check_mark' : ($urgent ? 'rotating_light' : ($level === 'info' ? 'bulb' : 'warning'))));
                    if ($url !== '') {
                        $h[] = 'Click: ' . $url;
                    }
                    if (!empty($c['token'])) {
                        $h[] = 'Authorization: Bearer ' . $c['token'];
                    }
                    $r = self::req('POST', $srv . '/' . $topic, $h, $body !== '' ? $body : $title);
                    $res = self::res($r, 'ntfy');
                    if ($res[0]) { // a real ntfy server answers with JSON that has an id and the topic
                        $j = json_decode($r[1], true);
                        if (!is_array($j) || empty($j['id']) || !isset($j['topic'])) {
                            return array(false, 'The server at ' . $srv . ' answered, but it does not look like an ntfy server, so nothing was delivered. The public ntfy server is https://ntfy.sh (ending in .sh). Check the Server address.');
                        }
                    }
                    return $res;
                case 'pushover':
                    $f = array('token' => isset($c['token']) ? $c['token'] : '', 'user' => isset($c['user']) ? $c['user'] : '', 'title' => $title, 'message' => $body !== '' ? $body : $title, 'priority' => $urgent ? 1 : 0);
                    if (!empty($c['device'])) {
                        $f['device'] = $c['device'];
                    }
                    if ($url !== '') {
                        $f['url'] = $url;
                        $f['url_title'] = 'Open Central Hub';
                    }
                    $r = self::req('POST', 'https://api.pushover.net/1/messages.json', array(), http_build_query($f));
                    $res = self::res($r, 'Pushover');
                    if ($res[0]) {
                        $j = json_decode($r[1], true);
                        if (!is_array($j) || (int) (isset($j['status']) ? $j['status'] : 0) !== 1) {
                            return array(false, 'Pushover did not accept the message');
                        }
                    }
                    return $res;
                case 'telegram':
                    $f = array('chat_id' => isset($c['chat']) ? $c['chat'] : '', 'text' => $title . ($body !== '' ? "\n" . $body : '') . ($url !== '' ? "\n" . $url : ''), 'disable_notification' => $urgent ? 'false' : 'true');
                    return self::res(self::req('POST', 'https://api.telegram.org/bot' . rawurlencode(isset($c['token']) ? $c['token'] : '') . '/sendMessage', array(), http_build_query($f)), 'Telegram');
                case 'discord':
                    $icon = $level === 'ok' ? '✅' : ($urgent ? '🚨' : ($level === 'info' ? '💡' : '⚠️'));
                    return self::res(self::req('POST', isset($c['url']) ? $c['url'] : '', array('Content-Type: application/json'), json_encode(array('username' => 'FPP Central Hub', 'content' => $icon . ' **' . $title . '**' . ($body !== '' ? "\n" . $body : '') . ($url !== '' ? "\n" . $url : '')))), 'Discord');
                case 'slack':
                    return self::res(self::req('POST', isset($c['url']) ? $c['url'] : '', array('Content-Type: application/json'), json_encode(array('text' => '*' . $title . '*' . ($body !== '' ? "\n" . $body : '') . ($url !== '' ? "\n<" . $url . '|Open Central Hub>' : '')))), 'Slack');
                case 'webhook':
                    $h = array('Content-Type: application/json');
                    if (!empty($c['auth'])) {
                        $h[] = 'Authorization: ' . $c['auth'];
                    }
                    return self::res(self::req('POST', isset($c['url']) ? $c['url'] : '', $h, json_encode(array('title' => $title, 'message' => $body, 'level' => $level, 'urgent' => $urgent, 'device' => isset($m['device']) ? $m['device'] : '', 'time' => date('c'), 'url' => $url))), 'Webhook');
                case 'sms':
                    $sid = trim(isset($c['sid']) ? $c['sid'] : '');
                    $txt = $title . ($body !== '' ? ' - ' . $body : '');
                    return self::res(self::req('POST', 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json', array(), http_build_query(array('From' => isset($c['from']) ? $c['from'] : '', 'To' => isset($c['to']) ? $c['to'] : '', 'Body' => substr($txt, 0, 300))), $sid . ':' . (isset($c['token']) ? $c['token'] : '')), 'Twilio');
                case 'email':
                    return self::smtp($c, '[FPP Hub] ' . $title, $body . ($url !== '' ? "\n\n" . $url : '') . "\n");
            }
        } catch (Throwable $e) {
            return array(false, $e->getMessage());
        }
        return array(false, 'Unknown channel type');
    }

    private static function smtpRead($s)
    {
        $out = '';
        while (($l = fgets($s, 1024)) !== false) {
            $out .= $l;
            if (strlen($l) < 4 || $l[3] !== '-') {
                break;
            }
        }
        return $out;
    }

    private static function smtpCmd($s, $cmd, $expect)
    {
        if ($cmd !== null) {
            fwrite($s, $cmd . "\r\n");
        }
        $r = self::smtpRead($s);
        if (strpos($expect, substr($r, 0, 3)) === false || $r === '') {
            throw new Exception('Mail server said: ' . trim($r ?: 'no answer'));
        }
        return $r;
    }

    private static function smtp(array $c, $subject, $text)
    {
        $host = trim(isset($c['host']) ? $c['host'] : '');
        $secure = isset($c['secure']) ? $c['secure'] : 'tls';
        $port = (int) (isset($c['port']) && $c['port'] !== '' ? $c['port'] : ($secure === 'ssl' ? 465 : ($secure === 'none' ? 25 : 587)));
        $from = trim(isset($c['from']) ? $c['from'] : '');
        $to = array_filter(array_map('trim', explode(',', isset($c['to']) ? $c['to'] : '')));
        if ($host === '' || $from === '' || !$to) {
            return array(false, 'Fill in the SMTP server, From and Send-to addresses');
        }
        $ssl = array('verify_peer' => empty($c['insecure']), 'verify_peer_name' => empty($c['insecure']));
        if (empty($c['insecure']) && ($ca = self::caFile()) !== '') {
            $ssl['cafile'] = $ca;
        }
        $s = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $en, $es, 12, STREAM_CLIENT_CONNECT, stream_context_create(array('ssl' => $ssl)));
        if (!$s) {
            return array(false, self::certHelp('Cannot connect to ' . $host . ':' . $port . ' (' . $es . ')'));
        }
        stream_set_timeout($s, 12);
        try {
            self::smtpCmd($s, null, '220');
            $me = gethostname() ?: 'fpp';
            self::smtpCmd($s, 'EHLO ' . $me, '250');
            if ($secure === 'tls') {
                self::smtpCmd($s, 'STARTTLS', '220');
                if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new Exception(self::certHelp('Could not start an encrypted connection (certificate problem?)'));
                }
                self::smtpCmd($s, 'EHLO ' . $me, '250');
            }
            if (!empty($c['user'])) {
                self::smtpCmd($s, 'AUTH LOGIN', '334');
                self::smtpCmd($s, base64_encode($c['user']), '334');
                self::smtpCmd($s, base64_encode(isset($c['pass']) ? $c['pass'] : ''), '235');
            }
            self::smtpCmd($s, 'MAIL FROM:<' . $from . '>', '250');
            foreach ($to as $t) {
                self::smtpCmd($s, 'RCPT TO:<' . $t . '>', '250 251');
            }
            self::smtpCmd($s, 'DATA', '354');
            $hdr = 'From: FPP Central Hub <' . $from . ">\r\nTo: " . implode(', ', $to) . "\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nDate: " . date('r') . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
            $body = preg_replace('/^\./m', '..', str_replace(array("\r\n", "\r"), "\n", $text));
            fwrite($s, $hdr . str_replace("\n", "\r\n", $body) . "\r\n.\r\n");
            self::smtpCmd($s, null, '250');
            @fwrite($s, "QUIT\r\n");
            fclose($s);
            return array(true, 'sent');
        } catch (Throwable $e) {
            @fclose($s);
            return array(false, $e->getMessage());
        }
    }

    /** Send through every enabled channel. Returns array(anyOk, array of "channel: problem"). */
    public static function sendAll(array $cfg, array $m)
    {
        $n = self::conf($cfg);
        if (empty($m['url']) && $n['link'] !== '') {
            $m['url'] = $n['link'];
        }
        $any = false;
        $errs = array();
        foreach ($n['channels'] as $c) {
            if (empty($c['enabled'])) {
                continue;
            }
            list($ok, $t) = self::send($c, $m);
            if ($ok) {
                $any = true;
            } else {
                $errs[] = $c['name'] . ': ' . $t;
            }
        }
        return array($any, $errs);
    }

    // ------------------------------------------------------------------ schedule watching

    /**
     * Ask an FPP for the scheduled windows between $from and $to during which a playlist must keep playing
     * (enabled playlist/sequence entries whose Repeat is "Immediate"). One-shot task entries are ignored on purpose.
     * Uses FPP's own schedule preview, so holidays, sunrise/sunset and priorities are already worked out.
     * Returns array(ok, error, windows[ playlist, start, end, stop ], schedulerEnabled).
     */
    public static function showWindows(array $d, $from, $to)
    {
        $r = HubNet::http(HubDrivers::base($d) . '/api/fppd/schedule/range?start=' . (int) $from . '&end=' . (int) $to, 'GET', null, 6000);
        if ($r['code'] === 404) {
            return array(false, 'This FPP is too old to preview its schedule - update FPP to use this check', array(), true);
        }
        if ($r['code'] !== 200) {
            return array(false, 'The schedule request failed (HTTP ' . $r['code'] . ')', array(), true);
        }
        $j = json_decode($r['body'], true);
        if (!is_array($j) || !isset($j['schedule']['items'])) {
            return array(false, 'Unexpected schedule reply from FPP', array(), true);
        }
        $out = array();
        foreach ($j['schedule']['items'] as $it) {
            if (!is_array($it) || empty($it['enabled']) || !empty($it['overridden']) || !in_array(isset($it['type']) ? $it['type'] : '', array('playlist', 'sequence'), true) || empty($it['repeat'])) {
                continue;
            }
            $out[] = array('playlist' => isset($it['playlist']) ? $it['playlist'] : '', 'start' => (int) $it['startTime'], 'end' => (int) $it['endTime'], 'stop' => isset($it['stopTypeStr']) ? $it['stopTypeStr'] : '');
        }
        usort($out, function ($a, $b) {
            return $a['start'] - $b['start'];
        });
        return array(true, '', $out, !isset($j['schedule']['enabled']) || !empty($j['schedule']['enabled']));
    }

    // ------------------------------------------------------------------ alert engine (called by the monitor)

    public static function quietNow(array $n, $now)
    {
        $q = $n['quiet'];
        if (empty($q['enabled'])) {
            return false;
        }
        $mins = function ($s) {
            list($h, $m) = array_map('intval', explode(':', $s));
            return $h * 60 + $m;
        };
        $cur = (int) date('G', $now) * 60 + (int) date('i', $now);
        $a = $mins($q['start']);
        $b = $mins($q['end']);
        if ($a === $b) {
            return false;
        }
        return $a < $b ? ($cur >= $a && $cur < $b) : ($cur >= $a || $cur < $b);
    }

    /** Queue one alert. Does nothing if notifications are off or the device is muted. */
    public static function raise(array $cfg, array &$N, $kind, $devId, $title, $body, $urgent = false, $level = 'warn')
    {
        $n = self::conf($cfg);
        if (!self::active($cfg) || empty($n['events'][$kind]) || ($devId && in_array($devId, $n['muted'], true))) {
            return;
        }
        $N['out'][] = array('t' => time(), 'title' => $title, 'body' => $body, 'urgent' => (bool) $urgent, 'level' => $level, 'dev' => (string) $devId, 'tries' => 0);
        $N['out'] = array_slice($N['out'], -40);
    }

    private static function dur($s)
    {
        $s = max(0, (int) $s);
        return $s >= 3600 ? floor($s / 3600) . ' h ' . floor(($s % 3600) / 60) . ' min' : ($s >= 120 ? floor($s / 60) . ' min' : $s . ' s');
    }

    /** Minutes since the most recent occurrence of an HH:MM time (0-1439). */
    private static function minsSince($hhmm, $now)
    {
        list($h, $m) = array_map('intval', explode(':', $hhmm));
        $cur = (int) date('G', $now) * 60 + (int) date('i', $now);
        return ($cur - ($h * 60 + $m) + 1440) % 1440;
    }

    /** The schedule time (HH:MM) of the most recent on/off edge, for the alert text. */
    private static function lastEdge(array $plug, $edge, $now)
    {
        $best = null;
        $bt = '';
        foreach ($plug['schedules'] as $sc) {
            $d = self::minsSince($sc[$edge], $now);
            if ($best === null || $d < $best) {
                $best = $d;
                $bt = $sc[$edge];
            }
        }
        return $bt === '' ? '' : date('g:i a', strtotime(date('Y-m-d', $now) . ' ' . $bt));
    }

    /** A schedule plug that is not in the state its schedule says: it did not turn on, or did not turn off. */
    private static function plugSchedule(array $cfg, array $plug, array $st, array &$s, array &$N, array $n, $now)
    {
        $win = HubSchedule::plugWindow($plug, $now) === true;
        if ($s['pw'] !== (int) $win) {
            $s['pwSince'] = $s['pw'] === -1 ? $now - 6 * 3600 : $now; // schedule edge just passed (after a restart, trust recent manual changes)
            $s['pw'] = (int) $win;
        }
        $state = !empty($st['online']) && isset($st['detail']['state']) ? $st['detail']['state'] : null;
        $bad = '';
        if ($win && $state === 'off') {
            $bad = 'on';
        } elseif (!$win && ($state === 'on' || $state === 'mixed')) {
            $bad = 'off';
        }
        if ($bad !== '') { // somebody switched it by hand since the schedule last changed: that is on purpose
            $stt = HubStore::state();
            if (isset($stt['manual'][$plug['id']]) && (int) $stt['manual'][$plug['id']] >= $s['pwSince']) {
                $bad = '';
            }
        }
        if ($bad === '') {
            if ($s['misSent']) {
                self::raise($cfg, $N, 'plugsched', $plug['id'], $plug['name'] . ' is back on schedule', 'It is now ' . strtoupper($s['mis'] === 'on' ? 'ON' : 'OFF') . ' as scheduled.', false, 'ok');
            }
            $s['mis'] = '';
            $s['misT'] = 0;
            $s['misSent'] = 0;
            return;
        }
        if ($s['mis'] !== $bad) {
            $s['mis'] = $bad;
            $s['misT'] = $now;
            $s['misSent'] = 0;
        }
        $since = max($s['misT'], $s['pwSince']);
        $wait = max(120, $n['delayMin'] * 60);
        $rep = $n['repeatMin'] * 60;
        $enf = false;
        foreach ($plug['schedules'] as $sc) {
            $enf = $enf || !empty($sc['enforce']);
        }
        $users = array();
        foreach ($cfg['devices'] as $o) {
            if (!empty($o['linkedPlug']['id']) && $o['linkedPlug']['id'] === $plug['id']) {
                $users[] = $o['name'];
            }
        }
        $powers = $users ? ' It powers ' . implode(', ', $users) . '.' : '';
        $how = $enf ? ' The Hub tried to switch it itself and could not - see the activity log.' : ' This schedule is not enforced by the Hub, so whatever should switch the plug (its own timer, app or another schedule) did not run - or turn on "Enforce" for this schedule so the Hub does it.';
        if (!$s['misSent'] && $now - $since >= $wait) {
            if ($bad === 'on') {
                self::raise($cfg, $N, 'plugsched', $plug['id'], $plug['name'] . ' did not turn on', '"' . $plug['name'] . '" was due to turn ON at ' . self::lastEdge($plug, 'on', $now) . ' but is still OFF after ' . self::dur($now - $since) . '.' . $powers . $how, true, 'bad');
            } else {
                self::raise($cfg, $N, 'plugsched', $plug['id'], $plug['name'] . ' did not turn off', '"' . $plug['name'] . '" was due to turn OFF at ' . self::lastEdge($plug, 'off', $now) . ' but is still ON after ' . self::dur($now - $since) . '.' . $powers . $how, false, 'warn');
            }
            $s['misSent'] = $now;
            $s['misLast'] = $now;
        } elseif ($s['misSent'] && $rep > 0 && $now - $s['misLast'] >= $rep) {
            self::raise($cfg, $N, 'plugsched', $plug['id'], $plug['name'] . ' is still ' . ($bad === 'on' ? 'off' : 'on') . ' against its schedule', 'Off schedule for ' . self::dur($now - $since) . '.', $bad === 'on', $bad === 'on' ? 'bad' : 'warn');
            $s['misLast'] = $now;
        }
    }

    /** Look at the latest statuses and queue alerts. $N is this engine's persistent state. */
    public static function process(array $cfg, array $statuses, array &$N, $now)
    {
        if (!isset($N['dev']) || !is_array($N['dev'])) {
            $N['dev'] = array();
        }
        if (!isset($N['out']) || !is_array($N['out'])) {
            $N['out'] = array();
        }
        if (!isset($N['held']) || !is_array($N['held'])) {
            $N['held'] = array();
        }
        if (!self::active($cfg)) {
            $N['dev'] = array();
            return;
        }
        $n = self::conf($cfg);
        $delay = $n['delayMin'] * 60;
        $rep = $n['repeatMin'] * 60;
        foreach ($cfg['devices'] as $d) {
            $id = $d['id'];
            if (!empty($d['hidden']) || in_array($id, $n['muted'], true) || !isset($statuses[$id])) {
                continue;
            }
            $st = $statuses[$id];
            $s = isset($N['dev'][$id]) && is_array($N['dev'][$id]) ? $N['dev'][$id] : array();
            $s = array_replace(array('off' => 0, 'offLast' => 0, 'upSince' => 0, 'plugOff' => 0, 'plugOffSent' => 0, 'fppd' => 0, 'fppdSent' => 0, 'hot' => 0, 'hotSent' => 0, 'issue' => '', 'issueT' => 0, 'issueSent' => '', 'winT' => 0, 'win' => 0, 'winEnd' => 0, 'winName' => '', 'idleT' => 0, 'noshowSent' => 0, 'noshowLast' => 0, 'pw' => -1, 'pwSince' => 0, 'mis' => '', 'misT' => 0, 'misSent' => 0, 'misLast' => 0), $s);
            $online = !empty($st['online']);
            $since = isset($st['since']) ? (int) $st['since'] : $now;
            $det = isset($st['detail']) && is_array($st['detail']) ? $st['detail'] : array();
            $label = $d['name'] . (!empty($d['ip']) ? ' (' . $d['ip'] . ')' : '');

            if ($d['kind'] === 'plug' && !empty($d['schedules'])) {
                self::plugSchedule($cfg, $d, $st, $s, $N, $n, $now);
            }

            list($exp, $plug) = HubMonitor::expectedUp($cfg, $d, $statuses, $now);
            if (!$exp) { // switched off on purpose: its plug is off, or its plug's schedule says it should be off
                $s['off'] = 0;
                $s['upSince'] = 0;
                $s['plugOff'] = 0;
                $s['plugOffSent'] = 0;
                $N['dev'][$id] = $s;
                continue;
            }
            if (empty($s['upSince'])) {
                $s['upSince'] = $now; // first moment it is supposed to be running (power just came on)
            }
            if (!$online) {
                $grace = $plug ? (int) (isset($d['watch']['bootGrace']) ? $d['watch']['bootGrace'] : 180) : 0; // time to boot after its plug turns on
                $schedOn = $plug && HubSchedule::plugWindow($plug, $now) === true;
                $plugState = $plug && isset($statuses[$plug['id']]['detail']['state']) ? $statuses[$plug['id']]['detail']['state'] : '';
                if ($schedOn && $plugState === 'off') {
                    // the schedule says the power should be on but the plug is still off: the schedule did not run (or failed)
                    $s['plugOff'] = $s['plugOff'] ?: $now;
                    $covered = !empty($n['events']['plugsched']) && !empty($plug['schedules']) && !in_array($plug['id'], $n['muted'], true); // the plug's own alert already explains this
                    if (!$s['plugOffSent'] && $now - $s['plugOff'] >= $delay) {
                        if (!$covered) {
                            self::raise($cfg, $N, 'offline', $id, $d['name'] . ' has no power', 'Its schedule says "' . $plug['name'] . '" should be ON, but the plug is still OFF, so ' . $label . ' cannot start. The scheduled turn-on may have failed.', true, 'bad');
                        }
                        $s['plugOffSent'] = $now;
                    }
                    $N['dev'][$id] = $s;
                    continue;
                }
                $s['plugOff'] = 0;
                $s['plugOffSent'] = 0;
                $down = $now - max($since, $s['upSince'] + $grace);
                if ($down >= $delay) {
                    if (!$s['off']) {
                        self::raise($cfg, $N, 'offline', $id, $d['name'] . ' is offline', $label . ' has not answered for ' . self::dur($down) . ($plug ? ' even though its power plug is on.' : '.'), $d['kind'] === 'fpp', 'bad');
                        $s['off'] = $now;
                        $s['offLast'] = $now;
                    } elseif ($rep > 0 && $now - $s['offLast'] >= $rep) {
                        self::raise($cfg, $N, 'offline', $id, $d['name'] . ' is still offline', 'Down for ' . self::dur($down) . '.', $d['kind'] === 'fpp', 'bad');
                        $s['offLast'] = $now;
                    }
                }
                $N['dev'][$id] = $s;
                continue;
            }
            $s['plugOff'] = 0;
            $s['plugOffSent'] = 0;
            if ($s['off']) {
                self::raise($cfg, $N, 'online', $id, $d['name'] . ' is back online', 'It was down for about ' . self::dur($now - $s['off'] + $delay) . '.', false, 'ok');
                $s['off'] = 0;
            }

            // FPPD stopped
            if ($d['kind'] === 'fpp' && isset($det['fppd']) && $det['fppd'] === false) {
                $s['fppd'] = $s['fppd'] ?: $now;
                if (!$s['fppdSent'] && $now - $s['fppd'] >= $delay) {
                    self::raise($cfg, $N, 'fppd', $id, $d['name'] . ': FPPD is not running', 'The player is up but the Falcon Player service (fppd) has stopped, so nothing is playing.', true, 'bad');
                    $s['fppdSent'] = $now;
                    $s['fppdLast'] = $now;
                } elseif ($s['fppdSent'] && $rep > 0 && $now - (isset($s['fppdLast']) ? $s['fppdLast'] : 0) >= $rep) {
                    self::raise($cfg, $N, 'fppd', $id, $d['name'] . ': FPPD is still not running', '', true, 'bad');
                    $s['fppdLast'] = $now;
                }
            } else {
                if ($s['fppdSent']) {
                    self::raise($cfg, $N, 'fppd', $id, $d['name'] . ': FPPD is running again', '', false, 'ok');
                }
                $s['fppd'] = 0;
                $s['fppdSent'] = 0;
            }

            // a repeating scheduled show that should be playing but is not
            if ($d['kind'] === 'fpp' && !empty($n['events']['noshow'])) {
                $mode = isset($det['mode']) ? $det['mode'] : '';
                $playing = isset($det['state']) && $det['state'] === 'playing';
                $canPlay = !in_array($mode, array('remote', 'bridge'), true) && !(isset($det['fppd']) && $det['fppd'] === false) && !(isset($det['schedEnabled']) && $det['schedEnabled'] === false);
                if ($canPlay && !$playing) {
                    if ($now - $s['winT'] >= 60) { // ask FPP what the schedule says (once a minute, only while idle)
                        $s['winT'] = $now;
                        $s['win'] = 0;
                        list($okw, , $wins, $schedOn) = self::showWindows($d, $now, $now + 60);
                        if ($okw && $schedOn) {
                            foreach ($wins as $w) {
                                if ($w['start'] <= $now && $w['end'] > $now) {
                                    $s['win'] = $w['start'];
                                    $s['winEnd'] = $w['end'];
                                    $s['winName'] = $w['playlist'];
                                    break;
                                }
                            }
                        }
                    }
                    if ($s['win'] && $now >= $s['winEnd']) {
                        $s['win'] = 0;
                    }
                    if ($s['win']) {
                        $s['idleT'] = $s['idleT'] ?: $now;
                        $stops = HubStore::state();
                        $stoppedByHub = isset($stops['stops'][$id]) && (int) $stops['stops'][$id] >= $s['win'];
                        $idleFor = $now - max($s['win'], $s['idleT']);
                        if (!$stoppedByHub && !$s['noshowSent'] && $idleFor >= max(60, $delay)) {
                            self::raise($cfg, $N, 'noshow', $id, $d['name'] . ': show is not playing', '"' . $s['winName'] . '" is scheduled to be playing (until ' . date('g:i a', $s['winEnd']) . ') but ' . $d['name'] . ' has been idle for ' . self::dur($idleFor) . '.', true, 'bad');
                            $s['noshowSent'] = $now;
                            $s['noshowLast'] = $now;
                        } elseif ($s['noshowSent'] && $rep > 0 && $now - $s['noshowLast'] >= $rep) {
                            self::raise($cfg, $N, 'noshow', $id, $d['name'] . ': show is still not playing', '"' . $s['winName'] . '" should be playing.', true, 'bad');
                            $s['noshowLast'] = $now;
                        }
                    } else {
                        $s['idleT'] = 0;
                        $s['noshowSent'] = 0;
                    }
                } else {
                    if ($s['noshowSent'] && $playing) {
                        self::raise($cfg, $N, 'noshow', $id, $d['name'] . ': show is playing again', '', false, 'ok');
                    }
                    $s['idleT'] = 0;
                    $s['noshowSent'] = 0;
                    $s['win'] = 0;
                    $s['winT'] = 0;
                }
            }

            // temperature
            if ($d['kind'] === 'fpp' && isset($det['temp']) && $det['temp'] !== null && (float) $det['temp'] > $n['tempC']) {
                $s['hot'] = $s['hot'] ?: $now;
                if (!$s['hotSent'] && $now - $s['hot'] >= 120) {
                    self::raise($cfg, $N, 'temp', $id, $d['name'] . ' is running hot', 'CPU temperature is ' . round($det['temp']) . ' C (alert level ' . $n['tempC'] . ' C).', false, 'warn');
                    $s['hotSent'] = $now;
                }
            } elseif (!isset($det['temp']) || $det['temp'] === null || (float) $det['temp'] < $n['tempC'] - 3) {
                $s['hot'] = 0;
                $s['hotSent'] = 0;
            }

            // counters / sensors
            if ($d['kind'] === 'sensor') {
                $issue = '';
                if (!empty($det['login'])) {
                    $issue = 'its login is needed or wrong - the Hub cannot read it';
                } elseif ($d['type'] === 'lidar' && isset($det['running']) && $det['running'] === false) {
                    $issue = 'the counter program has stopped';
                } elseif ($d['type'] === 'lidar' && isset($det['sensorOk']) && $det['sensorOk'] === false) {
                    $issue = 'the lidar sensor is reporting a fault';
                }
                if ($issue !== '') {
                    if ($s['issue'] !== $issue) {
                        $s['issue'] = $issue;
                        $s['issueT'] = $now;
                    }
                    if ($s['issueSent'] !== $issue && $now - $s['issueT'] >= $delay) {
                        self::raise($cfg, $N, 'sensor', $id, $d['name'] . ' needs attention', ucfirst($issue) . '.', false, 'warn');
                        $s['issueSent'] = $issue;
                    }
                } else {
                    if ($s['issueSent'] !== '') {
                        self::raise($cfg, $N, 'sensor', $id, $d['name'] . ' is working again', '', false, 'ok');
                    }
                    $s['issue'] = '';
                    $s['issueSent'] = '';
                }
            }
            $N['dev'][$id] = $s;
        }
        $ids = array_column($cfg['devices'], 'id');
        foreach (array_keys($N['dev']) as $k) {
            if (!in_array($k, $ids, true)) {
                unset($N['dev'][$k]);
            }
        }
    }

    /** Plain-language reasons why no alert has gone out (for the "Why no alert?" button). */
    public static function explain(array $cfg, array $statuses, array $N, $now)
    {
        $n = self::conf($cfg);
        $g = array();
        $g[] = array(HubMonitor::running(), HubMonitor::running() ? 'The background monitor is running (last check ' . self::dur($now - HubMonitor::heartbeat()) . ' ago).' : 'The background monitor is NOT running, so nothing is being checked or sent. Open Settings > Auto-recovery and press Start.');
        $on = 0;
        foreach ($n['channels'] as $c) {
            $on += !empty($c['enabled']) ? 1 : 0;
        }
        $g[] = array(!empty($n['enabled']), !empty($n['enabled']) ? 'Notifications are switched on.' : 'The "Send notifications" box is not ticked (or settings were not saved).');
        $g[] = array($on > 0, $on > 0 ? $on . ' place(s) to send to are switched on.' : 'No notification service is switched on.');
        $g[] = array(!empty($n['events']['offline']), !empty($n['events']['offline']) ? 'The "device goes offline" alert is on.' : 'The "A device goes offline" alert is unticked.');
        $q = self::quietNow($n, $now);
        $g[] = array(!$q, $q ? 'Quiet hours are active right now (' . $n['quiet']['start'] . '-' . $n['quiet']['end'] . '): only urgent alerts (a player offline, no power, FPPD stopped) are sent now; anything else - such as a controller offline - is held and sent as a summary when quiet hours end.' : 'Quiet hours are not active right now.');
        $held = isset($N['held']) ? count($N['held']) : 0;
        $out = isset($N['out']) ? count($N['out']) : 0;
        if ($held || $out) {
            $g[] = array(false, ($held ? $held . ' alert(s) are being held for quiet hours. ' : '') . ($out ? $out . ' alert(s) are waiting to be delivered (the last delivery failed - see the Activity log).' : ''));
        }
        $g[] = array(true, isset($N['last']['t']) ? 'Last alert sent: "' . $N['last']['title'] . '" ' . self::dur($now - $N['last']['t']) . ' ago.' : 'No alert has been sent yet by the monitor.');
        $devs = array();
        foreach ($cfg['devices'] as $d) {
            $id = $d['id'];
            $st = isset($statuses[$id]) ? $statuses[$id] : null;
            if (!empty($d['hidden']) || !$st || !empty($st['online'])) {
                continue;
            }
            $s = isset($N['dev'][$id]) && is_array($N['dev'][$id]) ? $N['dev'][$id] : array();
            $L = array();
            $why = '';
            if (in_array($id, $n['muted'], true)) {
                $why = 'You switched alerts off for this device (Which devices).';
            } else {
                list($exp, $plug) = HubMonitor::expectedUp($cfg, $d, $statuses, $now);
                if (!$exp) {
                    $ps = $plug && isset($statuses[$plug['id']]['detail']['state']) ? $statuses[$plug['id']]['detail']['state'] : '';
                    $why = 'Not reported on purpose: its smart plug "' . ($plug ? $plug['name'] : '?') . '" is ' . ($ps === 'off' ? 'OFF' : 'scheduled off right now') . ', so the device is expected to be down.';
                } elseif (!empty($s['off'])) {
                    $why = 'An alert WAS queued ' . self::dur($now - $s['off']) . ' ago' . ($q && $d['kind'] !== 'fpp' ? ' (held by quiet hours)' : '') . '. If nothing arrived, check the Activity log for "Notification not delivered" and use Send test.';
                } elseif (empty($s)) {
                    $why = 'The monitor has not looked at this device yet (it may have just started).';
                } else {
                    $grace = $plug ? (int) (isset($d['watch']['bootGrace']) ? $d['watch']['bootGrace'] : 180) : 0;
                    $started = max(isset($st['since']) ? (int) $st['since'] : $now, !empty($s['upSince']) ? (int) $s['upSince'] + $grace : 0);
                    $wait = $started + $n['delayMin'] * 60 - $now;
                    $why = $wait > 0 ? 'Still inside the waiting period - an alert goes out in about ' . self::dur($wait) . ' if it stays down.' : 'It has been down long enough; the alert should go out on the next check (every 15 s).';
                }
            }
            $devs[] = array('name' => $d['name'] . (!empty($d['ip']) ? ' (' . $d['ip'] . ')' : ''), 'why' => $why);
        }
        return array('global' => $g, 'devices' => $devs);
    }

    /** Deliver queued alerts, holding non-urgent ones during quiet hours and sending a digest afterwards. */
    public static function flush(array $cfg, array &$N, $now)
    {
        if (!self::active($cfg)) {
            $N['out'] = array();
            $N['held'] = array();
            return;
        }
        $n = self::conf($cfg);
        $quiet = self::quietNow($n, $now);
        $send = array();
        $keep = array();
        foreach ($N['out'] as $m) {
            if ($quiet && !($m['urgent'] && !empty($n['quiet']['urgent']))) {
                $N['held'][] = $m;
            } else {
                $send[] = $m;
            }
        }
        $N['held'] = array_slice($N['held'], -30);
        if (!$quiet && $N['held']) {
            $lines = array();
            foreach ($N['held'] as $h) {
                $lines[] = date('H:i', $h['t']) . '  ' . $h['title'];
            }
            array_unshift($send, array('t' => $now, 'title' => count($N['held']) . ' alert(s) during quiet hours', 'body' => implode("\n", array_slice($lines, 0, 15)), 'urgent' => false, 'level' => 'info', 'dev' => '', 'tries' => 0));
            $N['held'] = array();
        }
        foreach ($send as $m) {
            list($ok, $errs) = self::sendAll($cfg, $m);
            if (!$ok) {
                $m['tries'] = (isset($m['tries']) ? $m['tries'] : 0) + 1;
                if ($m['tries'] < 4) {
                    $keep[] = $m;
                }
                HubStore::logEvent('warn', 'Notification not delivered' . ($m['tries'] < 4 ? ' (will retry)' : ' (gave up)') . ': ' . ($errs ? implode('; ', $errs) : 'no channel enabled'));
            } else {
                $N['last'] = array('t' => $now, 'title' => $m['title']);
                if ($errs) {
                    HubStore::logEvent('warn', 'Notification problem: ' . implode('; ', $errs));
                }
            }
        }
        $N['out'] = $keep;
    }
}
