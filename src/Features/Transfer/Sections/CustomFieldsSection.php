<?php
namespace Bookster\Features\Transfer\Sections;

use Bookster\Features\Transfer\IdMap;
use Bookster\Features\Transfer\Rows;
use Bookster\Features\Transfer\SectionResult;
use Bookster\Features\Transfer\TransferSection;
use Bookster\Services\CleanService;
use Bookster\Features\Utils\SingletonTrait;

/**
 * Customer and appointment custom fields (Custom Fields add-on).
 *
 * Condition rules that target a service, agent, location or category hold that record's ref as `value`.
 * Import disables a field when such a rule points at a record that was not imported.
 *
 * @method static CustomFieldsSection get_instance()
 */
class CustomFieldsSection implements TransferSection {
    use SingletonTrait;

    public const SERVICE_CLASS = 'Bookster_Custom_Fields\Services\CustomFieldsService';
    public const GROUPS        = [ 'customer', 'appointment' ];

    /** Condition rule `target` => IdMap type of its `value`. */
    public const RULE_TARGETS = [
        'service'         => IdMap::SERVICE,
        'agent'           => IdMap::AGENT,
        'location'        => IdMap::LOCATION,
        'serviceCategory' => IdMap::SERVICE_CATEGORY,
    ];

    public function key(): string {
        return 'customFields';
    }

    public function is_available(): bool {
        return class_exists( self::SERVICE_CLASS );
    }

    public function export(): array {
        if ( ! $this->is_available() ) {
            return [];
        }

        return self::shape( call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] )->get_settings() );
    }

    /**
     * @param  array $settings Stored custom fields settings.
     * @return array{customer: array[], appointment: array[]}
     */
    public static function shape( array $settings ): array {
        $result = [];
        foreach ( self::GROUPS as $group ) {
            $result[ $group ] = array_values( $settings[ $group ] ?? [] );
        }
        return $result;
    }

    /**
     * A user import skips a field whose `id` already exists, since answers are stored by that `id`.
     * Setup-wizard data appends every field.
     *
     * @param  array $data
     * @param  IdMap $map
     * @param  bool  $as_demo_data
     * @return SectionResult
     */
    public function import( array $data, IdMap $map, bool $as_demo_data ): SectionResult {
        $result = new SectionResult();
        $total  = 0;
        foreach ( self::GROUPS as $group ) {
            $total += is_array( $data[ $group ] ?? null ) ? count( $data[ $group ] ) : 0;
        }
        if ( 0 === $total ) {
            return $result;
        }
        if ( ! $this->is_available() ) {
            $result->skip( 'Custom fields', 'The Custom Fields addon is not active.', $total );
            return $result;
        }

        $service  = call_user_func( [ self::SERVICE_CLASS, 'get_instance' ] );
        $settings = $service->get_settings();
        $imported = [];

        foreach ( self::GROUPS as $group ) {
            $fields       = is_array( $settings[ $group ] ?? null ) ? $settings[ $group ] : [];
            $existing_ids = array_flip( array_column( $fields, 'id' ) );

            foreach ( array_values( (array) ( $data[ $group ] ?? [] ) ) as $i => $field_data ) {
                $label  = Rows::label( $field_data, ucfirst( $group ) . ' field', $i, 'label' );
                $errors = self::validate_field( $field_data );
                if ( ! empty( $errors ) ) {
                    $result->skip( $label, implode( ' ', $errors ) );
                    continue;
                }
                if ( ! $as_demo_data && isset( $existing_ids[ $field_data['id'] ] ) ) {
                    $result->skip( $label, 'A field with this id already exists.' );
                    continue;
                }

                list( $field, $warnings ) = self::prepare_field( $field_data, $map );

                $fields[]                     = $field;
                $imported[ $group ][]         = $field;
                $existing_ids[ $field['id'] ] = true;
                $result->add_imported( 'custom_field', $field['id'] );
                foreach ( $warnings as $warning ) {
                    $result->warn( $label, $warning );
                }
            }//end foreach

            $settings[ $group ] = $fields;
        }//end foreach

        if ( $result->imported() > 0 ) {
            $service->patch_settings( $settings );
            if ( $as_demo_data ) {
                CleanService::get_instance()->mark_imported_custom_fields( $imported );
            }
        }

        return $result;
    }

    /**
     * The stored field, with record-targeting condition rules pointed at the target's records.
     *
     * A rule whose record was not imported is removed and the field disabled: an "is" rule
     * on a missing record never matched, so keeping the field on without it would widen it.
     *
     * @param  array $row A valid field row.
     * @param  IdMap $map
     * @return array{0: array, 1: string[]} The field, and warnings.
     */
    public static function prepare_field( array $row, IdMap $map ): array {
        $field = $row;
        if ( isset( $field['htmlContent'] ) ) {
            // The booking form renders it as raw HTML.
            $field['htmlContent'] = wp_kses_post( $field['htmlContent'] );
        }
        $rules = $row['conditions']['rules'] ?? null;
        if ( ! is_array( $rules ) ) {
            return [ $field, [] ];
        }

        $kept    = [];
        $dropped = 0;
        foreach ( $rules as $rule ) {
            $type = self::RULE_TARGETS[ $rule['target'] ?? '' ] ?? null;
            if ( null === $type || ! isset( $rule['value'] ) || '' === $rule['value'] ) {
                $kept[] = $rule;
                continue;
            }
            $target_id = $map->get( $type, $rule['value'] );
            if ( null === $target_id ) {
                ++$dropped;
                continue;
            }
            $rule['value'] = (string) $target_id;
            $kept[]        = $rule;
        }

        $field['conditions']['rules'] = $kept;
        if ( 0 === $dropped ) {
            return [ $field, [] ];
        }

        $warnings = [ sprintf( '%d condition rule(s) removed: the record they point at was not imported.', $dropped ) ];
        if ( ! empty( $field['enabled'] ) ) {
            $field['enabled'] = false;
            $warnings[]       = 'Imported disabled, since its conditions changed.';
        }
        return [ $field, $warnings ];
    }

    /**
     * @param  mixed $field
     * @return string[]
     */
    public static function validate_field( $field ): array {
        if ( ! is_array( $field ) ) {
            return [ 'must be an object.' ];
        }

        $errors = [];
        foreach ( [ 'id', 'label', 'inputType' ] as $key ) {
            if ( empty( $field[ $key ] ) || ! is_string( $field[ $key ] ) ) {
                $errors[] = "needs a $key.";
            }
        }
        if ( isset( $field['htmlContent'] ) && ! is_string( $field['htmlContent'] ) ) {
            $errors[] = 'htmlContent must be text.';
        }
        if ( isset( $field['conditions'] ) && ! is_array( $field['conditions'] ) ) {
            $errors[] = 'conditions must be an object.';
        }
        if ( isset( $field['conditions']['rules'] ) ) {
            if ( ! is_array( $field['conditions']['rules'] ) ) {
                $errors[] = 'conditions.rules must be a list.';
            } else {
                foreach ( $field['conditions']['rules'] as $rule ) {
                    if ( ! is_array( $rule ) ) {
                        $errors[] = 'conditions.rules must hold objects.';
                        break;
                    }
                    if ( isset( $rule['target'] ) && ! is_string( $rule['target'] ) ) {
                        $errors[] = 'conditions.rules target must be text.';
                        break;
                    }
                    if ( isset( $rule['value'] ) && ! is_string( $rule['value'] ) && ! is_int( $rule['value'] ) ) {
                        $errors[] = 'conditions.rules value must be text.';
                        break;
                    }
                }
            }
        }
        return $errors;
    }
}
