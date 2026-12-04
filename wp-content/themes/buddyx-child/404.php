<?php
/**
 * Fallback 404 template for BuddyX Child.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

$GLOBALS['enishi_error_code'] = '404';
require get_stylesheet_directory() . '/page-error.php';
