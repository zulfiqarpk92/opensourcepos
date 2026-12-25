<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/*
Returns a language line, or the fallback when the translation is missing/empty.
*/
function whatsapp_lang_line($key, $fallback)
{
	$CI =& get_instance();
	$line = $CI->lang->line($key);

	return ($line === FALSE || $line === NULL || $line === '') ? $fallback : $line;
}
