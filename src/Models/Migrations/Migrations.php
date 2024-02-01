<?php
namespace Bookster\Models\Migrations;

use Bookster\Features\Logger;
use Bookster\Services\ServicesCategoriesService;

/**
 * Core Migrations
 */
class Migrations {

    public static function do_migrations( $previous_version ) {
        if ( version_compare( $previous_version, '1.0.1', '<' ) ) {
            self::exec_migration( [ self::class, 'migrate_1_0_1' ] );
        }
    }

    public static function migrate_1_0_1() {
        $service_cate_service = ServicesCategoriesService::get_instance();
        if ( 0 === $service_cate_service->count_where( [] ) ) {
            $service_cate_service->insert(
                [
                    'name'        => 'Uncategorized',
                    'description' => 'Default category for services',
                ]
            );
        }
    }

    public static function exec_migration( $callback ) {
        try {
            $callback();
        } catch ( \Throwable $ex ) {
            Logger::log_throwable( $ex );
            throw $ex;
        }
    }
}
