<?php
/*

    Default MyBB AdminCP Structure

*/

define('IN_MYBB', 1);
define('IN_ADMINCP', 1);

define("ADMIN_IP_SEGMENTS", 0);
define("ADMIN_IPV6_SEGMENTS", 0);

require_once dirname(dirname(__FILE__)) . "/inc/init.php";

if (! isset($config['admin_dir']) || ! file_exists(MYBB_ROOT . $config['admin_dir'] . "/inc/class_page.php")) {
    $config['admin_dir'] = basename(dirname(__FILE__));
}

define('MYBB_ADMIN_DIR', MYBB_ROOT . $config['admin_dir'] . '/');
define('COPY_YEAR', my_date('Y', TIME_NOW));

require_once MYBB_ADMIN_DIR . "inc/class_page.php";
require_once MYBB_ADMIN_DIR . "inc/class_form.php";
require_once MYBB_ADMIN_DIR . "inc/class_table.php";
require_once MYBB_ADMIN_DIR . "inc/functions.php";
require_once MYBB_ROOT . "inc/functions_user.php";
require_once MYBB_ROOT . "inc/datahandlers/pm.php";

$pmhandler = new PMDataHandler();

if (! isset($cp_language)) {
    $lang->set_language($mybb->settings['cplanguage'], "admin");
}

// Load global language phrases
$lang->load("global");
$lang->load("messages", true);

/*

    MyBB - Loading AdminCP Styles

*/

if (! isset($cp_style)) {
    if (! empty($mybb->settings['cpstyle']) && file_exists(MYBB_ADMIN_DIR . "/styles/" . $mybb->settings['cpstyle'] . "/main.css")) {
        $cp_style = $mybb->settings['cpstyle'];
    } else {
        $cp_style = "default";
    }
}

$default_page = new DefaultPage;

/*

    Authentication Plugin (apiplugin) - Administrator Checks

*/

function reload_login()
{
    header("Location: index.php");
    die();
}

// No admin session - redirect to admincp login page
if (! isset($mybb->cookies['adminsid'])) {
    reload_login();
} else {
    $query         = $db->simple_select("adminsessions", "*", "sid='" . $db->escape_string($mybb->cookies['adminsid']) . "'");
    $admin_session = $db->fetch_array($query);

    // No matching admin session found
    if (empty($admin_session) || ! $admin_session['sid']) {
        reload_login();
    } else {
        $admin_session['data'] = my_unserialize($admin_session['data']);

        // Fetch the user from the admin session
        $mybb->user = get_user($admin_session['uid']);

        // Login key has changed - force logout
        if (! $mybb->user['uid'] || $mybb->user['loginkey'] !== $admin_session['loginkey']) {
            unset($mybb->user);
            reload_login();
        } else {
            // Admin CP sessions 2 hours old are expired
            if ($admin_session['lastactive'] < TIME_NOW - 7200) {
                $db->delete_query("adminsessions", "sid='" . $db->escape_string($mybb->cookies['adminsid']) . "'");
                unset($mybb->user);
                reload_login();
            }
            // If IP matching is set - check IP address against the session IP
            else if (ADMIN_IP_SEGMENTS > 0 && strpos($ip_address, ':') === false) {
                $exploded_ip       = explode(".", $ip_address);
                $exploded_admin_ip = explode(".", my_inet_ntop($admin_session['ip']));
                $matches           = 0;
                $valid_ip          = false;
                for ($i = 0; $i < ADMIN_IP_SEGMENTS; ++$i) {
                    if ($exploded_ip[$i] == $exploded_admin_ip[$i]) {
                        ++$matches;
                    }
                    if ($matches == ADMIN_IP_SEGMENTS) {
                        $valid_ip = true;
                        break;
                    }
                }

                // IP doesn't match properly - show message on logon screen
                if (! $valid_ip) {
                    unset($mybb->user);
                    reload_login();
                }
            } else if (ADMIN_IPV6_SEGMENTS > 0 && strpos($ip_address, ':') !== false) {
                // Expand IPv6 addresses
                $hex               = unpack("H*hex", my_inet_pton($ip_address));
                $expanded_ip       = substr(preg_replace("/([A-f0-9]{4})/", "$1:", $hex['hex']), 0, -1);
                $hex_admin         = unpack("H*hex", $admin_session['ip']);
                $expanded_admin_ip = substr(preg_replace("/([A-f0-9]{4})/", "$1:", $hex_admin['hex']), 0, -1);

                $exploded_ip       = explode(":", $expanded_ip);
                $exploded_admin_ip = explode(":", $expanded_admin_ip);
                $matches           = 0;
                $valid_ip          = false;
                for ($i = 0; $i < ADMIN_IPV6_SEGMENTS; ++$i) {
                    if ($exploded_ip[$i] == $exploded_admin_ip[$i]) {
                        ++$matches;
                    }
                    if ($matches == ADMIN_IPV6_SEGMENTS) {
                        $valid_ip = true;
                        break;
                    }
                }

                // IP doesn't match properly - show message on logon screen
                if (! $valid_ip) {
                    unset($mybb->user);
                    reload_login();
                }
            }
        }
    }
}

if (! isset($mybb->user['usergroup'])) {
    $mybbgroups = 1;
} else {
    $mybbgroups = $mybb->user['usergroup'] . "," . $mybb->user['additionalgroups'];
}
$mybb->usergroup = usergroup_permissions($mybbgroups);

$is_super_admin = false;
if (isset($mybb->user['uid'])) {
    $is_super_admin = is_super_admin($mybb->user['uid']);
}

if (empty($mybb->usergroup['cancp']) && ! $is_super_admin || ! $mybb->user['uid']) {
    $uid = 0;
    if (isset($mybb->user['uid'])) {
        $uid = (int) $mybb->user['uid'];
    }
    $db->delete_query("adminsessions", "uid = '{$uid}'");
    unset($mybb->user);
    my_unsetcookie('adminsid');
    if ($mybb->get_input('do') == 'login') {
        reload_login();
    }
}

/*

    Authentication Plugin (apiplugin) - Helper Functions

*/

function pmhandler_send($subject, $message, $uid)
{
    /*
        MyBB PM (Private Message) Handler
    */

    global $mybb, $pmhandler;

    $pm = [
        "subject" => $subject,
        "message" => $message,
        "fromid"  => (int) $mybb->settings['apiplugin_pmsender'], // from authentication plugin settings
        "toid"    => [(int) $uid],
        "options" => [
            "savecopy" => 0,
        ],
    ];
    $pmhandler->set_data($pm);

    if ($pmhandler->validate_pm()) {
        $pmhandler->insert_pm();
    }
}

function default_pfooter($uid = null)
{
    /*
        Authentication Plugin (apiplugin) - Default AdminCP Footer
        => template for the AdminCP footer
    */

    global $default_page;

    $url = '';
    if (empty($uid)) {
        $url = 'index.php?module=user-users';
    } else {
        $url = 'index.php?module=user-users&action=edit&uid=' . $uid;
    }

    echo <<<EOD
    </tbody>
        </table>
        </div>
        <a href="{$url}" class="button-main">
            Return back
        </a>
    EOD;
    $default_page->output_footer(); // MyBB footer
}

function default_pheader()
{
    /*
        Authentication Plugin (apiplugin) - Default AdminCP Header
        => template for the AdminCP header
    */

    global $cp_style, $default_page;

    $default_page->style = $cp_style;
    $default_page->add_breadcrumb_item('Authentication Plugin');
    $default_page->output_header('Authentication Plugin');
}

function make_log($uid = null, $timestamp = null, $iplog = null, $lastused_token = null, $lastused_hwid = null, $tag = null, $status = null, $owner = null)
{
    /*
        Authentication Plugin (apiplugin) - Logging Function
        => executes an SQL query to create a log entry
    */

    global $db;

    $log_query = $db->write_query("INSERT INTO `" . TABLE_PREFIX . "plugin_apiplugin_stats` (`uid`, `datelog`, `iplog`, `lastapi`, `lasthwid`, `tag`, `status`, `owner`) VALUES ('{$uid}', '{$timestamp}', '{$iplog}', '{$lastused_token}', '{$lastused_hwid}', '{$tag}', '{$status}', '{$owner}');");
}

/*

    Authentication Plugin (apiplugin) - Page Handlers

*/

function render_history($history_type, $uid)
{
    /*
        Authentication Plugin (apiplugin) – History Rendering Handler
        => renders history based on the selected `$history_type` parameter
    */

    global $db, $mybb, $default_page;

    default_pheader(); // site layout header
    $user = get_user($uid);

    if ($history_type == "history-token") {
        $query = $db->write_query("SELECT `lastapi`, `iplog`, `datelog`, `tag` FROM `" . TABLE_PREFIX . "plugin_apiplugin_stats` WHERE uid='{$uid}' AND (`tag`='authreset' OR `tag`='tokenregen')");

        echo <<<EOD
        <div class="border_wrapper">
            <div class="title">All time stats for the user - <code>{$user['username']}</code></div>
                <table class="general" cellspacing="0">
                    <thead>
                        <tr>
                            <th>Authentication Token</th>
                            <th>Request IP</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
        EOD;

        while ($row = $db->fetch_array($query)) {
            echo <<<EOD
                <tr class="first">
                <tr>
            EOD;

            switch ($row['tag']) {
                case 'authreset':
                    echo "<td><b>Reset</b> of <code>{$row['lastapi']}</code> (User Reset)</td>";
                    break;

                case 'tokenregen':
                    echo "<td><b>Token Regeneration</b> - <code>{$row['lastapi']}</code></td>";
                    break;
            }

            echo <<<EOD
                    <td>{$row['iplog']}</td>
                    <td>{$row['datelog']}</td>
                </tr>
            EOD;
        }

        $admin_actions = $db->write_query("SELECT `lastapi`, `datelog`, `tag` FROM `" . TABLE_PREFIX . "plugin_apiplugin_stats` WHERE uid='{$uid}' AND `tag`='tokenterminate'");
        $action        = $db->fetch_array($admin_actions);
        $owner         = get_user((int) $action['owner']);

        if (! empty($action)) {
            echo <<<EOD
            </tbody>
                </table>
            </div>
            <div class="border_wrapper">
            <div class="title">Administrator Actions History for <code>{$user['username']}</code></div>
                <table class="general" cellspacing="0">
                    <thead>
                        <tr>
                            <th>Action</th>
                            <th>Action Information</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
            EOD;

            // Process the first row
            do {
                echo <<<EOD
                        <tr class="first">
                            <td><b>Token Termination</b></td>
                            <td>Termination of <code>{$action['lastapi']}</code></td>
                            <td>{$action['datelog']}</td>
                        </tr>
                    EOD;

            } while ($action = $db->fetch_array($admin_actions)); // fetch next rows

            echo <<<EOD
            </div>
            </tbody>
                </table>
            EOD;
        } else {
            echo <<<EOD
            </tbody>
                </table>
            EOD;
        }
    } else if ($history_type == "history-hwid") {
        $query = $db->write_query("SELECT `lasthwid`, `iplog`, `datelog` FROM `" . TABLE_PREFIX . "plugin_apiplugin_stats` WHERE uid='{$uid}' AND `tag`='hwidregistration'");

        echo <<<EOD
        <div class="border_wrapper">
            <div class="title">All time stats for the user - <code>{$user['username']}</code></div>
                <table class="general" cellspacing="0">
                    <thead>
                        <tr>
                            <th>HWID</th>
                            <th>Request IP</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
        EOD;

        while ($row = $db->fetch_array($query)) {
            echo <<<EOD
                <tr class="first">
                <tr>
                    <td><b>HWID Registration</b> - <code>{$row['lasthwid']}</code></td>
                    <td>{$row['iplog']}</td>
                    <td>{$row['datelog']}</td>
                </tr>
            EOD;
        }

        $admin_actions = $db->write_query("SELECT `lasthwid`, `datelog`, `tag`, `status`, `owner` FROM `" . TABLE_PREFIX . "plugin_apiplugin_stats` WHERE uid='{$uid}' AND (`tag`='hwidterminate' OR `tag`='hwidreset') AND (`status`='done' OR `status`='disapprove')");
        $action        = $db->fetch_array($admin_actions);

        if (! empty($action)) {
            echo <<<EOD
            </tbody>
                </table>
            </div>
            <div class="border_wrapper">
            <div class="title">Administrator Actions History for <code>{$user['username']}</code></div>
                <table class="general" cellspacing="0">
                    <thead>
                        <tr>
                            <th>Action</th>
                            <th>Action Information</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
            EOD;

            // Process the first row
            do {
                if ($action['status'] == 'done' && $action['tag'] == 'hwidreset') {
                    $owner = get_user((int) $action['owner']);
                    echo <<<EOD
                        <tr class="first">
                            <td><b>Approved HWID Reset</b></td>
                            <td>Action approved by <b>{$owner['username']}</b></td>
                            <td>{$action['datelog']}</td>
                        </tr>
                    EOD;
                } else if ($action['status'] = 'disapprove' && $action['tag'] == 'hwidreset') {
                    echo <<<EOD
                        <tr class="first">
                            <td><b>Disapproved HWID Reset</b></td>
                            <td>Action disapproved by <b>{$owner['username']}</td>
                            <td>{$action['datelog']}</td>
                        </tr>
                    EOD;
                } else if ($action['tag'] == 'hwidterminate') {
                    echo <<<EOD
                        <tr class="first">
                            <td><b>Termination</b></td>
                            <td>Termination of <code>{$action['lasthwid']}</code></td>
                            <td>{$action['datelog']}</td>
                        </tr>
                    EOD;
                }

            } while ($action = $db->fetch_array($admin_actions)); // fetch next rows

            echo <<<EOD
            </div>
            </tbody>
                </table>
            EOD;
        } else {
            echo <<<EOD
            </tbody>
                </table>
            EOD;
        }

    }

    default_pfooter($uid); // site layout footer
}

function render_terminate($terminate_type, $uid)
{
    /*
        Authentication Plugin (apiplugin) - Termination Rendering Handler
        => renders the status page after processing the `$terminate_type` parameter
    */

    global $db, $default_page;

    default_pheader(); // site layout header
    $user      = get_user($uid);
    $timestamp = date('Y-m-d H:i:s');

    if ($terminate_type == "terminate-token") {
        $oldtoken_query = $db->write_query("SELECT `authtoken` FROM `" . TABLE_PREFIX . "users` WHERE uid='{$uid}'");
        $lastused_token = $db->fetch_field($oldtoken_query, 'authtoken');

        if (empty($lastused_token)) {
            $default_page->output_error("Could not terminate " . $user['username'] . "'s token, as the user does not have an active token. Please try again.");
        } else {
            $tokenterminate_query = $db->write_query("UPDATE `" . TABLE_PREFIX . "users` SET `authtoken` = '' WHERE uid='{$uid}';");
            make_log($uid, $timestamp, '', $lastused_token, '', 'tokenterminate', 'done');

            $default_page->output_inline_message('Sucessfully terminated ' . $user['username'] . "'s authentication token.");
        }

    } else if ($terminate_type == "terminate-hwid") {
        $oldhwid_query = $db->write_query("SELECT `hwid` FROM `" . TABLE_PREFIX . "users` WHERE uid='{$uid}'");
        $lastused_hwid = $db->fetch_field($oldhwid_query, 'hwid');

        if (empty($lastused_hwid)) {
            $default_page->output_error("Could not terminate " . $user['username'] . "'s HWID, as the user does not have an active HWID. Please try again.");
        } else {
            $hwidterminate_query = $db->write_query("UPDATE `" . TABLE_PREFIX . "users` SET `hwid` = '' WHERE uid='{$uid}';");
            make_log($uid, $timestamp, '', '', $lastused_hwid, 'hwidterminate', 'done');

            $default_page->output_inline_message('Sucessfully terminated ' . $user['username'] . "'s HWID.");
        }
    }

    default_pfooter($uid); // site layout footer
}

function render_error($string)
{
    /*
        Authentication Plugin (apiplugin) - Error Rendering Handler
        => renders an error page with the description provided via the `$string` parameter
    */

    global $default_page;
    default_pheader(); // site layout header
    $default_page->output_error($string);
    default_pfooter(); // site layout footer
}

function render_approvehwid($uid)
{
    /*
        Authentication Plugin (apiplugin) - HWID Approval Rendering Handler
        => approves HWID change requests & clears the user's HWID
        => outputs a success status message
    */

    global $db, $mybb, $pmhandler, $default_page;

    default_pheader(); // site layout header
    $user  = get_user($uid);
    $owner = $mybb->user['uid'];

    $approve = $db->write_query(
        "UPDATE " . TABLE_PREFIX . "plugin_apiplugin_stats
         SET `status` = 'done', `owner` = {$owner}
         WHERE `uid` = '1'
           AND `tag` = 'hwidreset'
           AND `status` = 'ongoing'
           AND `owner` = '{$uid}'"
    );

    $hwidterminate_query = $db->write_query("UPDATE `" . TABLE_PREFIX . "users` SET `hwid` = '' WHERE uid='{$uid}';");

    $default_page->output_inline_message('Sucessfully approved ' . $user['username'] . "'s HWID request. User may need to relaunch the application to register their HWID.");
    pmhandler_send('Your HWID Request Status', 'Hello, your HWID request has been approved.', $uid);
    default_pfooter($uid); // site layout footer
}

function render_rejecthwid($uid)
{
    /*
        Authentication Plugin (apiplugin) - HWID Rejection Rendering Handler
        => rejects HWID change requests
        => outputs a success status message
    */

    global $db, $mybb, $default_page;

    default_pheader(); // site layout header
    $user  = get_user($uid);
    $owner = $mybb->user['uid'];

    $disapprove = $db->write_query(
        "UPDATE " . TABLE_PREFIX . "plugin_apiplugin_stats
     SET `status` = 'disapprove', `owner` = '{$owner}'
     WHERE `uid` = '1'
       AND `tag` = 'hwidreset'
       AND `status` = 'ongoing'
       AND `owner` = '{$uid}'"
    );

    $default_page->output_inline_message('Sucessfully rejected ' . $user['username'] . "'s HWID request.");
    pmhandler_send('Your HWID Request Status', 'Hello, we are sorry but your HWID request has been rejected.', $uid);
    default_pfooter($uid); // site layout footer
}

/*

    Authentication Plugin (apiplugin) - Request Handling

*/
if($_SERVER['REQUEST_METHOD'] === "POST"){
    if (isset($_POST["action"])) {
        $page_action = $_POST["action"];
        if (isset($_POST["uid"])) {
            $uid       = preg_replace('/\D+/', '', $_POST["uid"]); // keeping only numbers
            $page_type = substr($page_action, 0, 3);

            verify_post_check($mybb->get_input('my_post_key')); // CSRF protection
            switch ($page_type) {
                case "ter": // Terminate
                    render_terminate($page_action, $uid);
                    break;
                case "app": // Approve HWID request
                    render_approvehwid($uid);
                    break;
                case "dis": // Reject HWID request
                    render_rejecthwid($uid);
                    break;
                default:
                    render_error('Invalid/broken URL parameters. Please try again.');
            }
        } else {
            render_error('Missing URL parameters. Please try again.');
        }
    }
}
else if($_SERVER['REQUEST_METHOD'] === "GET"){
    if (isset($_GET["action"])){
        $page_action = $_GET["action"];
        if (isset($_GET["uid"])){
            $uid       = preg_replace('/\D+/', '', $_GET["uid"]);
            render_history($page_action, $uid);
        }
        else {
            render_error('Missing URL parameters. Please try again.');
        }
    }
    else {
        render_error('Missing URL parameters. Please try again.');
    }
}