<?php
namespace Bookster\Features\Scripts;

/**
 * Script Name Constants
 */
class ScriptName {

    public const STYLE_BOOKSTER      = 'bookster/style/bookster';
    /** @deprecated no longer registered; the booking form uses the theme's font */
    public const STYLE_BOOKSTER_FONT = 'bookster/style/bookster-font';
    public const STYLE_ADMIN_HIDDEN  = 'bookster/style/admin-hidden';
    public const STYLE_INCLUDE       = 'bookster/style/include-style';
    public const STYLE_RESET_THEME   = 'bookster/style/reset-theme';

    /** @deprecated will remove, use ES_MODULE_LIBS */
    public const LIB_CORE       = 'bookster/module/core';
    public const LIB_BOOKING    = 'bookster/module/booking';
    public const LIB_ICONS      = 'bookster/module/icons';
    public const LIB_COMPONENTS = 'bookster/module/components';

    public const PAGE_MANAGER      = '@bookster/page-manager';
    public const PAGE_AGENT        = '@bookster/page-agent';
    public const PAGE_SETUP_WIZARD = '@bookster/page-setup-wizard';

    public const BLOCK_BOOKING_BUTTON     = '@bookster/block-booking-button';
    public const LAZY_LOAD_BOOKING_BUTTON = '@bookster/lazy-load-booking-button';
    public const BLOCK_BOOKING_FORM       = '@bookster/block-booking-form';
    public const BLOCK_CUSTOMER_DASHBOARD = '@bookster/block-customer-dashboard';

    /** ES Module script deps container */
    public const ES_MODULE_LIBS = '@bookster/libs';

    /** Classic script deps container */
    public const CLASSIC_SCRIPT_LIBS = 'bookster/classic-libs';
}
