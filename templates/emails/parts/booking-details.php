<?php
defined( 'ABSPATH' ) || exit;
if ( ! isset( $params ) || ! isset( $params['booking_details'] ) ) {
    throw new Exception( 'Error Invalid Mail Template Params' );
}
$booking_details = $params['booking_details']->meta_value;
$format_price    = $params['format_price'];
/**
 * @var \Bookster\Models\AppointmentMetaModel $booking_details
 */

/**
 * Render boking details item
 *
 * @param  mixed $label
 * @param  mixed $content
 * @return void
 */
function render_booking_details_item( $label, $amount, $custom_wrap = '' ) {
    ?>
<div style="display: flex; <?php echo esc_attr( $custom_wrap ); ?>">
    <div style="margin-right: 10px;width: 65%">
        <?php echo esc_html( $label ); ?>
    </div>
    <div style="width: 35%; text-align: right;"><?php echo esc_html( $amount ); ?></div>
</div>
<?php
}
?>

<?php
if ( ! empty( $booking_details->booking->items ) ) {
    foreach ( $booking_details->booking->items as $item ) {
        $label   = $item->title . ' ( ' . $format_price( $item->unitPrice ) . ' x' . $item->quantity . ' )';
        $content = $format_price( $item->amount );
        render_booking_details_item( $label, $content );
    }
}
?>

<?php
if ( ! empty( $booking_details->adjustment->items ) ) {
    foreach ( $booking_details->adjustment->items as $item ) {
        render_booking_details_item( $item->title, $format_price( $item->formula[1] ) );
    }
}
?>

<?php
if ( ! empty( $booking_details->tax->items ) ) {
    $custom_wrap = 'font-weight: 600; font-size: 15px; margin-top: 5px; margin-bottom: 5px;';
    render_booking_details_item( 'Subtotal', $format_price( $booking_details->adjustment->subtotal ), $custom_wrap );
    foreach ( $booking_details->tax->items as $item ) {
        render_booking_details_item( $item->title, $format_price( $item->formula[1] ) );
    }
}//end if
?>

<div
    style="font-size: 20px;font-weight: 600;display: flex;justify-content: space-between;margin-top: 10px;margin-bottom: 20px; padding-top: 10px; border-top: 1px dashed #000000">
    <div style="width: 50%;">
        <?php echo esc_html__( 'Total', 'bookster' ); ?></div>
    <div style="width: 50%; text-align: right;">
        <?php echo esc_html( $format_price( $booking_details->tax->total ) ); ?></div>
</div>