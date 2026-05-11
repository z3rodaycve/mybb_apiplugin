<?php
define('IN_MYBB', 1);
define('THIS_SCRIPT', 'authentication.php');
require_once __DIR__ . '/global.php';
require_once MYBB_ROOT . "inc/datahandlers/pm.php";

$pmhandler = new PMDataHandler();
$message   = '';

/*

	Authentication Plugin (apiplugin) - Helper Functions

*/

function pmhandler_send($subject, $message)
{
    /*
        MyBB PM (Private Message) Handler
    */

    global $mybb, $pmhandler;

    $pm = [
        "subject" => $subject,
        "message" => $message,
        "fromid"  => (int) $mybb->settings['apiplugin_pmsender'],
        "toid"    => [(int) $mybb->settings['apiplugin_pmreceiver']],
        "options" => [
            "savecopy" => 0,
        ],
    ];
    $pmhandler->set_data($pm);

    if ($pmhandler->validate_pm()) {
        $pmhandler->insert_pm();
    }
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

function ugcheck_permissions()
{
    /*
        Authentication Plugin (apiplugin) - Usergroup Check
        => checks whether the user belongs to the user group specified in the `apiplugin_group` setting
    */

    global $mybb;

    $settings_ug = (int) $mybb->settings['apiplugin_group'];
    $groups      = explode(',', $mybb->user['additionalgroups']);
    $groups[]    = $mybb->user['usergroup'];

    if (in_array($settings_ug, $groups)) {
        return true;
    } else {
        return false;
    }
}

function show_popup($type, $title = null, $description = null)
{
    /*
        Authentication Plugin (apiplugin) - Popup Function
        => handling error & success messages
    */

    $result = '';

    if ($type == 'error') {
        $result .= "<div class='error'>";
        $result .= "<p><em>{$title}</em></p>";
        $result .= "<ul><li>{$description}</li></ul></div><br>";
    } else if ($type == 'success') {
        $result .= "<div class='success_message' style='border: 1px solid; padding: 5px;'>";
        $result .= $description;
        $result .= "</div><br>";
    }
    return $result;
}

/*

	Authentication Plugin (apiplugin) - Main Logic

*/
function authenticate($token)
{
    /*
        Authentication Plugin (apiplugin) - Main Authenticate Function
        => executes an SQL query to validate the API token
    */

    global $db;

    $token_san   = $db->escape_string($token);
    $token_query = $db->write_query("
	    SELECT
	    	uid,
	        username,
	        email,
	        authtoken,
	        hwid,
	        INET_NTOA(regip) AS forum_regip,
	        INET_NTOA(lastip) AS forum_lastip

	    FROM " . TABLE_PREFIX . "users
	    WHERE authtoken='" . $token_san . "'
	    LIMIT 1
	");
    $result = $db->fetch_array($token_query);
    return $result;
}

if (! empty($_POST['action'])) {
    /*
        Authentication Plugin (apiplugin) - Reset Auth Functions
        => handles API token reset & HWID change requests
    */

    if ($mybb->user['uid']) { // only runs when user is logged in
        $user_uid = (int) $mybb->user['uid'];

        $default_info = $db->write_query("
				    SELECT
				    	uid,
				        hwid,
				        authtoken,
				        INET6_NTOA(lastip) AS forum_lastip

				    FROM " . TABLE_PREFIX . "users
				    WHERE uid='" . $user_uid . "'
				    LIMIT 1
		");
        $result = $db->fetch_array($default_info);

        if ($_POST['action'] == "reset") {
            /*
		        If the action is `reset`, the user's API key is reset and a new one is generated
    		*/

            if (ugcheck_permissions()) {
                $interval_conv = ((int) $mybb->settings['apiplugin_tokenlimit'] / 60);
                $log_check     = $db->write_query("
					    SELECT
					    	tag,
					        status,
					        datelog

					    FROM " . TABLE_PREFIX . "plugin_apiplugin_stats
					    WHERE uid='" . $user_uid . "' AND status='done' AND tag='authreset' AND datelog >= (NOW() - INTERVAL {$interval_conv} MINUTE)
					    LIMIT 1
					");

                if ($db->num_rows($log_check) > 0) {
                    $message = show_popup('error', "Ratelimit Error", "We have blocked your request to reset your API authentication, due to you sending another request within " . $interval_conv . " minute/s.");
                } else {
                    $api_key = hash('sha256', $mybb->user['uid'] . ';' . $mybb->user['lastip'] . 'reset=' . (string) rand());
                    $db->update_query("users", ["authtoken" => $api_key], "uid=" . (int) $mybb->user['uid']);

                    // logging
                    $timestamp = date('Y-m-d H:i:s');
                    make_log($user_uid, $timestamp, $result['forum_lastip'], $result['authtoken'], '', "authreset", "done", $user_uid);

                    $message = show_popup('success', '', "Successfully reset your API Token.");
                }
            }
        } else if ($_POST['action'] == "hwidreset") {
            /*
		        If the action is `hwidreset`, a request for an HWID change is created.
    		*/

            if (ugcheck_permissions()) {
                $log_check = $db->write_query("
				    SELECT
				    	tag,
				        status

				    FROM " . TABLE_PREFIX . "plugin_apiplugin_stats
				    WHERE uid='" . $user_uid . "' AND status='ongoing' AND tag='hwidreset'
				    LIMIT 1
				");

                if ($db->num_rows($log_check) > 0) {
                    $message = show_popup('error', "Please correct the following errors before continuing:", "You already have an ongoing HWID reset request. Please wait for Administrators to review your request.");
                } else {
                    // logging
                    $timestamp = date('Y-m-d H:i:s');
                    make_log($user_uid, $timestamp, $result['forum_lastip'], '', $result['hwid'], "hwidreset", "ongoing", $user_uid);

                    $message = show_popup('success', '', "Successfully requested an HWID change. Please wait for Administrators to review your request.");

                    $user = get_user($user_uid);
                    pmhandler_send("New HWID Request from a member", "Hello!\n A member (UID: " . $user_uid . " / " . $user['username'] . ") has requested a HWID request.");
                }
            }
        }
    }
}

if (! empty($_POST["authentication"])) {
    /*
	        Authentication Plugin (apiplugin) - 3rd Party App Authentication
	        => handles API token & HWID validation
	    */
    $auth = new stdClass();

    if (! empty($_POST["appsecret"])) {
        $query = $db->simple_select("plugin_apiplugin", "appsecret", "appsecret='" . $db->escape_string($_POST["appsecret"]) . "'");

        // Checking for application secret
        if ($db->num_rows($query) > 0) {
            $res = authenticate($_POST["authentication"]);
            if ($res != "") {
                if ($res["hwid"] == $_POST["hwid"]) {
                    /*
					        The authentication was successful
			    		*/
                    $auth->status        = 1;
                    $auth->token         = $res["authtoken"];
                    $auth->hwid          = $res["hwid"];
                    $auth->mybb_username = $res["username"];
                    $auth->mybb_email    = $res["email"];
                    $auth->mybb_regip    = $res["forum_regip"];
                    $auth->mybb_lastip   = $res["forum_lastip"];
                } else if (empty($res["hwid"])) {
                    /*
					        The authentication was successful, but we had to log the HWID. (first time user)
			    		*/
                    global $db;

                    $res["hwid"] = $_POST["hwid"];
                    $uid         = (int) $res["uid"];
                    $timestamp   = date('Y-m-d H:i:s');

                    $db->update_query("users", ["hwid" => $res["hwid"]], "uid=" . $uid);

                    // logging
                    make_log($uid, $timestamp, $res['forum_lastip'], '', $res['hwid'], "hwidregistration", "done", $uid);

                    $auth->status        = 1;
                    $auth->uid           = $res["uid"];
                    $auth->token         = $res["authtoken"];
                    $auth->hwid          = $res["hwid"];
                    $auth->mybb_username = $res["username"];
                    $auth->mybb_email    = $res["email"];
                    $auth->mybb_regip    = $res["forum_regip"];
                    $auth->mybb_lastip   = $res["forum_lastip"];
                } else {
                    /*
					        The authentication was not successful, provided HWID does not match the user's HWID.
			    		*/
                    $auth->status = 2;
                }
            } else {
                /*
					    The authentication was not successful, provided API key is invalid.
			    	*/
                $auth->status = 0;
            }
        } else {
            /*
					The authentication was not successful, provided Application Secret does not match.
			    */
            $auth->status = 3;
        }
    } else {
        /*
				The authentication was not successful, because of missing `appsecret` parameter.
			*/
        $auth->status = 4;
    }

    $auth_json = json_encode($auth);
    echo $auth_json;
    exit();
}

/*

    Authentication Plugin (apiplugin) - Front-end Rendering

*/

if (! $mybb->user['uid']) {
    $api_key = "";
    $message = show_popup('error', "Please correct the following errors before continuing:", "To see your authentication details, you have to be logged in.");
} else {
    if (! ugcheck_permissions()) {
        $api_key = "Insufficient permissions";
        $message = show_popup('error', "You are not upgraded", "If you want to get your authentication API details, you have to upgrade to higher usergroup.");
    } else {
        $uid       = (int) $mybb->user['uid'];
        $query     = $db->simple_select("users", "authtoken", "uid=" . $uid);
        $api_key   = $db->fetch_field($query, "authtoken");
        $timestamp = date('Y-m-d H:i:s');

        if (empty($api_key)) {
            $api_key = hash('sha256', $uid . ';' . $mybb->user['lastip'] . ';' . $timestamp);
            $db->update_query("users", ["authtoken" => $api_key], "uid=" . $uid);

            $lastip_query = $db->simple_select("users", "lastip", "uid=" . $uid);
            $last_ip      = my_inet_ntop($db->fetch_field($lastip_query, "lastip"));

            make_log($uid, $timestamp, $last_ip, $api_key, '', "tokenregen", "done", $uid);
        }
    }
}

add_breadcrumb("Authentication", "authentication.php");
eval('$html = "' . $templates->get("apiplugin_template") . '";');
output_page($html);
