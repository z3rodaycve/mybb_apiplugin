<?php
if(!defined("IN_MYBB"))
{
	die("Direct initialization of this file is not allowed.");
}

/*

    MyBB Plugin Default Logic
    => Initializes MyBB plugin hooks and defines the plugin metadata/description

*/

// Plugin Hooks
$plugins->add_hook('admin_user_users_edit_overview', 'apiplugin_render');
$plugins->add_hook('admin_user_users_start', 'apiplugin_user');

function apiplugin_info()
{
	/*
        MyBB Plugin Information
    */
	return array(
		"name"			=> "External API Authentication",
		"description"	=> "Use your MyBB forum as a authentication for your apps (mods, trainers...)",
		"website"		=> "https://github.com/z3rodaycve",
		"author"		=> "z3rodaycve",
		"authorsite"	=> "https://github.com/z3rodaycve",
		"version"		=> "1.0.0",
		"guid" 			=> "",
		"codename"		=> "apiplugin",
		"compatibility" => "*"
	);
}

function apiplugin_install()
{
	/*
        MyBB Plugin Installation
        => creates the `plugin_apiplugin` database table with an `appsecret` column that is later used for authentication server.
    */

	global $db;
	$collation = $db->build_create_table_collation();

    $db->write_query("
	    CREATE TABLE `" . TABLE_PREFIX . "plugin_apiplugin` (
	        `isActivated` TINYINT(1) NOT NULL DEFAULT 0,
	        `appsecret` TEXT NOT NULL DEFAULT ''
	    ) ENGINE=MyISAM {$collation};
	");
    $db->insert_query("plugin_apiplugin", [
	    "isActivated" => 1,
	    "appsecret"   => ""
	]);

	// Statistics Database Table (tracking API/HWID token changes)
    $db->write_query("
	    CREATE TABLE `" . TABLE_PREFIX . "plugin_apiplugin_stats` (
	        `uid` INT(10) NOT NULL,
	        `datelog` DATETIME NOT NULL,
	        `iplog` TEXT NOT NULL,
	        `lastapi` TEXT NOT NULL,
	        `lasthwid` TEXT NOT NULL,
	        `tag` TEXT NOT NULL,
	        `status` TEXT NOT NULL,
	        `owner` INT(10) NOT NULL
	    ) ENGINE=MyISAM {$collation};
	");
}

function apiplugin_is_installed()
{
	/*
        MyBB Plugin Installation Check
        => verifies whether `plugin_apiplugin` database table exists
    */
	global $db;

    if($db->table_exists("plugin_apiplugin"))
    {
        return true;
    }
    return false;
}

function apiplugin_uninstall()
{
	/*
        MyBB Plugin Uninstallation
        => handles plugin removal, including the removal of the `plugin_apiplugin`, `plugin_apiplugin_stats` database tables and all `apiplugin` settings
    */

	global $db;
	require_once MYBB_ROOT . "inc/adminfunctions_templates.php"; // required for editing plugin settings

	if($db->table_exists("plugin_apiplugin"))
	{
        $db->write_query("DROP TABLE `" . TABLE_PREFIX . "plugin_apiplugin`");
	}

	if($db->table_exists("plugin_apiplugin_stats"))
	{
        $db->write_query("DROP TABLE `" . TABLE_PREFIX . "plugin_apiplugin_stats`");
	}

	$db->delete_query("settinggroups", "name = 'apiplugin_settings'");

	$settings = array(
		"apiplugin_group",
		"apiplugin_appsecret",
		"apiplugin_tokenlimit",
		"apiplugin_pmsender",
		"apiplugin_pmreceiver"
	);
	$settings = "'" . implode("','", $settings) . "'";
	$db->delete_query("settings", "name IN ({$settings})");

	rebuild_settings();

	$templates = array(
		"apiplugin_template"
	);
	$templates = "'" . implode("','", $templates) . "'";
	$db->delete_query("templates", "title IN ({$templates})");
}

function apiplugin_activate()
{
	/*
        MyBB Plugin Activation
        => creates the initial `apiplugin` settings
        => generates `appsecret` using sha256  
        => creates the authentication template
    */

	global $db, $groupscache;
	require_once MYBB_ROOT . "inc/adminfunctions_templates.php"; // required for editing plugin settings

	// usergroup names fetching
	$options = [];

	foreach ($groupscache as $gid => $group) 
	{
	    $options[$gid] = $group['title'];
	}

	$usergroup_names = [];

	foreach ($options as $gid => $name) 
	{
	    $usergroup_names[] = $gid . "=" . $name;
	}

	$usergroups = implode("\n", $usergroup_names);

	$random_appsecret = hash('sha256', random_bytes(256)); // default application secret

	if($db->table_exists("plugin_apiplugin"))
	{
        $settings_group = array(
			"name" => "apiplugin_settings",
			"title" => "External API Authentication Properties",
			"description" => "",
			"disporder" => "1",
			"isdefault" => 0
		);
		$db->insert_query("settinggroups", $settings_group);
		$gid = $db->insert_id();

		$settings = array();
		$settings[] = array(
			"name" => "apiplugin_group",
			"title" => "Please select which usergroup you would like to activate API:",
			"description" => "Select which usergroup will receive the API functionality.",
			"optionscode" => "select\n" . $usergroups,
			"value" => "2"
		);
		$settings[] = array(
			"name" => "apiplugin_appsecret",
			"title" => "Your Application Secret:",
			"description" => "Your generated Application Secret (<strong>Do not share it with anyone!</strong>)",
			"optionscode" => "text",
			"value" => $random_appsecret
		);
		$settings[] = array(
			"name" => "apiplugin_tokenlimit",
			"title" => "Ratelimit for API Token re-issue:",
			"description" => "Please enter a ratelimit value in seconds, that will limit the user from generating another api token. (default value ~600s/10min)",
			"optionscode" => "text",
			"value" => "600"
		);
		$settings[] = array(
			"name" => "apiplugin_pmsender",
			"title" => "Who should be sending PM notifications (UID):",
			"description" => "Please enter UID of user, who will be sending HWID request notifications. (default value 0 ~ MyBB System User)",
			"optionscode" => "text",
			"value" => "0"
		);
		$settings[] = array(
			"name" => "apiplugin_pmreceiver",
			"title" => "Who should be receiving administrator PM notifications (UID):",
			"description" => "Please enter UID of user, who will be receiving HWID request notifications from other users.",
			"optionscode" => "text",
			"value" => "1"
		);
		$i = 1;
		foreach($settings as $setting)
		{
			$insert = array(
				"name" => $db->escape_string($setting['name']),
				"title" => $db->escape_string($setting['title']),
				"description" => $db->escape_string($setting['description']),
				"optionscode" => $db->escape_string($setting['optionscode']),
				"value" => $db->escape_string($setting['value']),
				"disporder" => intval($i),
				"gid" => intval($gid),
			);
			$db->insert_query("settings", $insert);
			$i++;
		}

		rebuild_settings();

		$templates = array();
		$templates[] = array(
			"title" => "apiplugin_template",
			"template" => '<html><head><title>Authentication</title>{$headerinclude}</head><body>{$header}{$message}<table border="0" cellspacing="1" cellpadding="4" class="tborder"><tr><td class="thead"><span class="smalltext"> <strong>API Authentication</strong></span></td> </tr><tr> <td class="trow1"> 
				<!-- To access this forums authentication, you need to be in at least {required} usergroup. Please upgrade your account and try again. --> 
				<label for="api_token" >Your API token:</label> 
				<input disabled value="{$api_key}" name="api_token" id="api_token"></input>
				<p class="small">This is your API token for accessing forum software. Please be aware that your API token is locked to a single HWID. To change your HWID, contact your Administrator.</p>
				<form action="authentication.php" method="POST">
					<input type="hidden" name="action" id="action" value="reset"></input>
					<button id="submit">Reset API Token</button>
				</form>
				<form action="authentication.php" method="POST">
					<input type="hidden" name="action" id="action" value="hwidreset"></input>
					<button id="submit">Request HWID change</button>
				</form></td></tr></table>{$footer}</body></html>'
		);
		foreach($templates as $template)
		{
			$insert = array(
				"title" => $db->escape_string($template['title']),
				"template" => $db->escape_string($template['template']),
				"sid" => "-1",
				"version" => "1000",
				"dateline" => TIME_NOW
			);
			$db->insert_query("templates", $insert);
		}

		// App Secret
		$plugin_dbupdate = array(
	        		"appsecret" => $random_appsecret
	        	);
	   	$plugin_update = $db->update_query('plugin_apiplugin', $plugin_dbupdate, "1=1");
	}
}

function apiplugin_deactivate()
{
	/*
        MyBB Plugin Deactivation
        => removes all `apiplugin` settings
        => deletes the `apiplugin_template`
    */

	global $db;

	require_once MYBB_ROOT . "inc/adminfunctions_templates.php"; // required for editing plugin settings

	$db->delete_query("settinggroups", "name = 'apiplugin_settings'");

	$settings = array(
		"apiplugin_group",
		"apiplugin_appsecret",
		"apiplugin_tokenlimit",
		"apiplugin_pmsender"
	);
	$settings = "'" . implode("','", $settings) . "'";
	$db->delete_query("settings", "name IN ({$settings})");

	rebuild_settings();

	$templates = array(
		"apiplugin_template"
	);
	$templates = "'" . implode("','", $templates) . "'";
	$db->delete_query("templates", "title IN ({$templates})");
}


/*

    Authentication Plugin (apiplugin) - Core Logic
    => contains all front-end logic
    
*/

function apiplugin_render()
{
	/*
    	Authentication Plugin (apiplugin) - AdminCP Rendering
    	=> renders authentication options for the selected user in the AdminCP
	*/

	global $user, $db;

	$hwid = $user['hwid'];
	$auth_token = $user['authtoken'];

	if (empty($auth_token)){
		$auth_token = "None";
	}
	
	if (empty($hwid)){
		$hwid = "None";
	}

	$active_hwid_reset = $db->write_query("
			    SELECT 
			    	datelog,
			        tag,
			        iplog

			    FROM " . TABLE_PREFIX . "plugin_apiplugin_stats
			    WHERE uid='" . $user['uid'] . "' AND status='ongoing' AND tag='hwidreset'
			    LIMIT 1
	");
	$datelog = $db->fetch_field($active_hwid_reset, 'datelog');

	if ($db->num_rows($active_hwid_reset) > 0){
		$table = new Table;
    	$table->construct_header('Active Requests', array('colspan' => 1));

		$table->construct_cell($datelog . ' | <b>Active HWID change request </b> <a href="authcp.php?action=approve-hwid&uid=' . $user['uid'] . '" class="button-main">Approve</a><a href="authcp.php?action=disapprove-hwid&uid=' . $user['uid'] . '" class="button-main">Disapprove</a>');
     	$table->construct_row();
     	$table->output('Authentication Plugin');
	}

	/*
	
	Authentication Information Table

	*/
	$table = new Table;
    $table->construct_header('Authentication Information', array('colspan' => 1));

    $table->construct_cell('<b>Current HWID:</b> <code>' . $hwid . '</code> <a href="authcp.php?action=history-hwid&uid=' . $user['uid'] . '" class="button-main">View History</a><a href="authcp.php?action=terminate-hwid&uid=' . $user['uid'] . '" class="button-main">Terminate</a>');
    $table->construct_row();

    $table->construct_cell('<b>Current Authentication Token:</b> <code>' . $auth_token . '</code> <a href="authcp.php?action=history-token&uid=' . $user['uid'] . '" class="button-main">View History</a><a href="authcp.php?action=terminate-token&uid=' . $user['uid'] . '" class="button-main">Terminate</a>');
    $table->construct_row();

    $table->output('Authentication Plugin');
}

function apiplugin_user()
{
	/*
    	Authentication Plugin AdminCP Notification
    	=> handles notifications for ongoing HWID requests
	*/

	global $db, $page;

	$active_hwid_reset = $db->write_query("
			    SELECT 
			    	datelog,
			        tag,
			        iplog

			    FROM " . TABLE_PREFIX . "plugin_apiplugin_stats
			    WHERE status='ongoing' AND tag='hwidreset'
	");

	if ($db->num_rows($active_hwid_reset) > 0)
	{
		$page->output_inline_message('You have an ongoing HWID requests.');
	}
}

?>