<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/maintenance.php';
require_once __DIR__ . '/includes/lifecycle.php';

LocalSearchSEO\lifecycle_each_site( is_multisite(), 'LocalSearchSEO\lifecycle_uninstall_site' );
