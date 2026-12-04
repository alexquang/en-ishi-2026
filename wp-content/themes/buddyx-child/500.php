<?php
/**
 * Fallback 500 template for BuddyX Child.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

$GLOBALS['enishi_error_code'] = '500';
require get_stylesheet_directory() . '/page-error.php';
