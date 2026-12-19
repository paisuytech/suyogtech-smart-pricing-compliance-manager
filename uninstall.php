<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
// Preserve shared product settings and price records for audit and rollback.
wp_clear_scheduled_hook('spcm_poll');
delete_option('spcm_live');
