<?php

/**
 * Plugin Name: EventExpo B2B Core
 * Description: Company accounts, administrator-managed events, and historical registrations.
 * Version: 1.0.0
 * Text Domain: eventexpo
 * Domain Path: /languages
 * Author: EventExpo
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once plugin_dir_path( __FILE__ ) . 'includes/shared/presentation.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/shared/languages.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/shared/language-content.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/shared/account-privacy.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/auth/language-integration.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/companies/companies.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/companies/company-service.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/auth/company-accounts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/auth/company-auth.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/companies/company-profile.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/companies/companies-directory.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/events.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/event-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/event-service.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/event-access.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/event-list.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/company-home.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/events/event-public-profile.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/registration-requests.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/event-registration-fields.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/notifications.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/event-registrations.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/email-identity.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/email-migration.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/registration-tools.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/company-registrations.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/my-registrations.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/registrations/registration-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/shared/retired-notifications.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/notifications/event-notifications.php';

require_once plugin_dir_path( __FILE__ ) . 'includes/meetings/meeting-storage.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/meetings/meeting-slots.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/meetings/meeting-service.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/meetings/meeting-notifications.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/meetings/meeting-pages.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/meetings/meeting-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/landing/landing.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/landing/landing-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/landing/landing-seo.php';

register_activation_hook( __FILE__, 'b2b_install_meetings' );
register_activation_hook( __FILE__, 'b2b_add_company_role' );
register_activation_hook( __FILE__, 'b2b_install_company_registrations' );
register_deactivation_hook( __FILE__, function () {
    wp_clear_scheduled_hook( 'b2b_cleanup_unverified_accounts' );
    wp_clear_scheduled_hook( 'b2b_meeting_statuses' );
    wp_clear_scheduled_hook( 'b2b_meeting_reminders' );
} );

require_once plugin_dir_path( __FILE__ ) . 'includes/admin/company-status.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/companies-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/overview.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/events-admin.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/auth/company-approval.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/company-review.php';
