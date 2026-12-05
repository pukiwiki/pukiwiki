<?php
// PukiWiki - Yet another WikiWikiWeb clone.
// plugin.php
// Copyright
//   2002-2021 PukiWiki Development Team
//   2001-2002 Originally written by yu-ji
// License: GPL v2 or (at your option) any later version
//
// Plugin related functions

define('PKWK_PLUGIN_CALL_TIME_LIMIT', 768);

// Cache of plugins having 'autoload' function ($plugin_autoload = TRUE)
define('PKWK_PLUGIN_AUTOLOAD_CACHE', 'autoload.dat');

// Set global variables for plugins
function set_plugin_messages($messages)
{
	foreach ($messages as $name=>$val)
		if (! isset($GLOBALS[$name]))
			$GLOBALS[$name] = $val;
}

// Check plugin '$name' is here
function exist_plugin($name)
{
	global $vars;
	static $exist = array(), $count = array();

	$name = strtolower($name);
	if(isset($exist[$name])) {
		if (++$count[$name] > PKWK_PLUGIN_CALL_TIME_LIMIT)
			die('Alert: plugin "' . htmlsc($name) .
			'" was called over ' . PKWK_PLUGIN_CALL_TIME_LIMIT .
			' times. SPAM or someting?<br />' . "\n" .
			'<a href="' . get_base_uri() . '?cmd=edit&amp;page='.
			rawurlencode($vars['page']) . '">Try to edit this page</a><br />' . "\n" .
			'<a href="' . get_base_uri() . '">Return to frontpage</a>');
		return $exist[$name];
	}

	if (preg_match('/^\w{1,64}$/', $name) &&
	    file_exists(PLUGIN_DIR . $name . '.inc.php')) {
	    	$exist[$name] = TRUE;
	    	$count[$name] = 1;
		require_once(PLUGIN_DIR . $name . '.inc.php');
		return TRUE;
	} else {
	    	$exist[$name] = FALSE;
	    	$count[$name] = 1;
		return FALSE;
	}
}

// Check if plugin API 'autoload' exists
function exist_plugin_autoload($name) {
	if (function_exists('plugin_' . $name . '_autoload')) {
		return TRUE;
	}
	if (exist_plugin($name)) {
		return function_exists('plugin_' . $name . '_autoload');
	}
	return FALSE;
}

// Check if plugin API 'action' exists
function exist_plugin_action($name) {
	if (function_exists('plugin_' . $name . '_action')) {
		return TRUE;
	}
	if (exist_plugin($name)) {
		return function_exists('plugin_' . $name . '_action');
	}
	return FALSE;
}

// Check if plugin API 'convert' exists
function exist_plugin_convert($name) {
	if (function_exists('plugin_' . $name . '_convert')) {
		return TRUE;
	}
	if (exist_plugin($name)) {
		return function_exists('plugin_' . $name . '_convert');
	}
	return FALSE;
}

// Check if plugin API 'inline' exists
function exist_plugin_inline($name) {
	if (function_exists('plugin_' . $name . '_inline')) {
		return TRUE;
	}
	if (exist_plugin($name)) {
		return function_exists('plugin_' . $name . '_inline');
	}
	return FALSE;
}

// Call 'init' function for the plugin
// NOTE: Returning FALSE means "An erorr occurerd"
function do_plugin_init($name)
{
	static $done = array();

	if (! isset($done[$name])) {
		$func = 'plugin_' . $name . '_init';
		$done[$name] = (! function_exists($func) || call_user_func($func) !== FALSE);
	}

	return $done[$name];
}

// Call 'autoload' function for plugins in $plugin_autoload
function do_plugin_autoload()
{
	global $plugin_autoload;

	if (! isset($plugin_autoload)) return;
	if ($plugin_autoload === TRUE) {
		$names = get_plugin_autoload_list();
	} else if (is_array($plugin_autoload)) {
		$names = $plugin_autoload;
	} else {
		return;
	}

	foreach ($names as $name) {
		if (! exist_plugin($name)) {
			die_message('Autoload plugin not found: ' . htmlsc($name));
		}
		if (exist_plugin_autoload($name)) {
			call_user_func('plugin_' . $name . '_autoload');
		}
	}
}

// Call API 'action' of the plugin
function do_plugin_action($name)
{
	if (! exist_plugin_action($name)) return array();

	if (do_plugin_init($name) === FALSE) {
		die_message('Plugin init failed: ' . htmlsc($name));
	}

	$retvar = call_user_func('plugin_' . $name . '_action');

	// Insert a hidden field, supports idenrtifying text enconding
	if (PKWK_ENCODING_HINT != '')
		$retvar =  preg_replace('/(<form[^>]*>)/', '$1' . "\n" .
			'<div><input type="hidden" name="encode_hint" value="' .
			PKWK_ENCODING_HINT . '" /></div>', $retvar);

	return $retvar;
}

// Call API 'convert' of the plugin
function do_plugin_convert($name, $args = '')
{
	global $digest;

	if (do_plugin_init($name) === FALSE) {
		return '[Plugin init failed: ' . htmlsc($name) . ']';
	}

	if (! PKWKEXP_DISABLE_MULTILINE_PLUGIN_HACK) {
		// Multiline plugin?
		$pos  = strpos($args, "\r"); // "\r" is just a delimiter
		if ($pos !== FALSE) {
			$body = substr($args, $pos + 1);
			$args = substr($args, 0, $pos);
		}
	}

	if ($args === '') {
		$aryargs = array();                 // #plugin()
	} else {
		$aryargs = csv_explode(',', $args); // #plugin(A,B,C,D)
	}
	if (! PKWKEXP_DISABLE_MULTILINE_PLUGIN_HACK) {
		if (isset($body)) $aryargs[] = & $body;     // #plugin(){{body}}
	}

	$_digest = $digest;
	$retvar  = call_user_func_array('plugin_' . $name . '_convert', $aryargs);
	$digest  = $_digest; // Revert

	if ($retvar === FALSE) {
		return htmlsc('#' . $name .
			($args != '' ? '(' . $args . ')' : ''));
	} else if (PKWK_ENCODING_HINT != '') {
		// Insert a hidden field, supports idenrtifying text enconding
		return preg_replace('/(<form[^>]*>)/', '$1 ' . "\n" .
			'<div><input type="hidden" name="encode_hint" value="' .
			PKWK_ENCODING_HINT . '" /></div>', $retvar);
	} else {
		return $retvar;
	}
}

// Call API 'inline' of the plugin
function do_plugin_inline($name, $args, & $body)
{
	global $digest;

	if (do_plugin_init($name) === FALSE) {
		return '[Plugin init failed: ' . htmlsc($name) . ']';
	}

	if ($args === '') {
		$aryargs = array();
	} else {
		$aryargs = csv_explode(',', $args);
	}

	// NOTE: A reference of $body is always the last argument
	$aryargs[] = & $body; // func_num_args() != 0

	$_digest = $digest;
	$retvar  = call_user_func_array('plugin_' . $name . '_inline', $aryargs);
	$digest  = $_digest; // Revert

	if($retvar === FALSE) {
		// Do nothing
		return htmlsc('&' . $name . ($args ? '(' . $args . ')' : '') . ';');
	} else {
		return $retvar;
	}
}

// Get names of plugins in the cache of 'autoload' plugins
// NOTE: Returning FALSE means "The cache is outdated"
function get_plugin_autoload_cache()
{
	$autoloadfile = CACHE_DIR . PKWK_PLUGIN_AUTOLOAD_CACHE;
	if (! file_exists($autoloadfile) ||
	    filemtime($autoloadfile) < filemtime(PLUGIN_DIR)) return FALSE;

	$lines = file($autoloadfile);
	if (!$lines) return array();
	$names = array();
	foreach ($lines as $line) {
		list ($time, $name) = explode("\t", rtrim($line));
		$file = PLUGIN_DIR . $name . '.inc.php';
		if (! file_exists($file) || filemtime($file) != $time) return FALSE;
		$names[] = $name;
	}
	return $names;
}

// Get names of plugins having 'autoload' function (cached in CACHE_DIR)
// NOTE: Remove CACHE_DIR/autoload.dat after adding 'autoload' function to an existing plugin
function get_plugin_autoload_list()
{
	$names = get_plugin_autoload_cache();
	if ($names !== FALSE) return $names;

	// Scan plugin files as text (without loading them)
	$names = array();
	$dp = @opendir(PLUGIN_DIR) or die_message('PLUGIN_DIR/ is not found or not readable.');
	while (($file = readdir($dp)) !== FALSE) {
		if (preg_match('/^(\w{1,64})\.inc\.php$/', $file, $matches)) {
			$source = file_get_contents(PLUGIN_DIR . $file);
			if (preg_match('/^\s*function\s+plugin_' . $matches[1] . '_autoload\s*\(/mi', $source)) {
				$names[] = $matches[1];
			}
		}
	}
	closedir($dp);
	sort($names);

	// Re-create PKWK_PLUGIN_AUTOLOAD_CACHE
	$autoloadfile = CACHE_DIR . PKWK_PLUGIN_AUTOLOAD_CACHE;
	pkwk_touch_file($autoloadfile);
	$fp = fopen($autoloadfile, 'r+') or
		die_message('Cannot open ' . 'CACHE_DIR/' . PKWK_PLUGIN_AUTOLOAD_CACHE);
	set_file_buffer($fp, 0);
	flock($fp, LOCK_EX);
	ftruncate($fp, 0);
	rewind($fp);
	foreach ($names as $name)
		fputs($fp, filemtime(PLUGIN_DIR . $name . '.inc.php') . "\t" . $name . "\n");
	flock($fp, LOCK_UN);
	fclose($fp);

	return $names;
}

// Registered hooks ($hook_name => array of callbacks)
function & pkwk_hooks()
{
	static $hooks = array();
	return $hooks;
}

// Register a hook
function pkwk_add_hook($hook_name, $callback)
{
	$hooks = & pkwk_hooks();
	$hooks[$hook_name][] = $callback;
}

// Call callbacks of the hook and return their results
function pkwk_run_hook($hook_name)
{
	$hooks = & pkwk_hooks();
	$results = array();
	if (! isset($hooks[$hook_name])) return $results;

	$args = func_get_args();
	array_shift($args);
	foreach ($hooks[$hook_name] as $callback) {
		$results[] = call_user_func_array($callback, $args);
	}
	return $results;
}
