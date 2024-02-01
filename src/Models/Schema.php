<?php
namespace Bookster\Models;

/**
 * Core Schema
 */
class Schema {

    public static function create_tables() {

        $sql  = '';
        $sql .= ServiceCategoryModel::get_schema();
        $sql .= ServiceModel::get_schema();
        $sql .= ServiceMetaModel::get_schema();

        $sql .= AgentModel::get_schema();
        $sql .= AgentMetaModel::get_schema();

        $sql .= CustomerModel::get_schema();
        $sql .= CustomerMetaModel::get_schema();

        $sql .= AppointmentModel::get_schema();
        $sql .= AppointmentMetaModel::get_schema();
        $sql .= AppointmentAgentModel::get_schema();
        $sql .= AppointmentCustomerModel::get_schema();
        $sql .= TransactionModel::get_schema();

        $sql .= AvailableAgentServiceModel::get_schema();

        $sql .= LogModel::get_schema();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    public static function delete_tables() {
        global $wpdb;

        // phpcs:disable
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . ServiceCategoryModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . ServiceModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . ServiceMetaModel::TABLE . ';' ) );

        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AgentModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AgentMetaModel::TABLE . ';' ) );

        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . CustomerModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . CustomerMetaModel::TABLE . ';' ) );

        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AppointmentModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AppointmentMetaModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AppointmentAgentModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AppointmentCustomerModel::TABLE . ';' ) );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . TransactionModel::TABLE . ';' ) );

        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . AvailableAgentServiceModel::TABLE . ';' ) );

        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . LogModel::TABLE . ';' ) );
        // phpcs:enable
    }
}
