<?php
defined( 'ABSPATH' ) || exit;

if ( ! isset( $params ) || ! isset( $params['appt'] ) || ! isset( $params['customer'] ) ) {
    throw new Exception( 'Error Invalid Mail Template Params' );
}

$appt        = $params['appt'];
$customer    = $params['customer'];
$transaction = $params['transaction'];
/**
 * @var \Bookster\Models\AppointmentModel $appt
 * @var \Bookster\Models\TransactionModel|null $transaction
 * @var \Bookster\Models\CustomerModel $customer
 */

$new_booking_customer_header  = '<p style="margin:0px"> ' . esc_html__( 'Hi', 'bookster' ) . ' ' . esc_attr( $customer->first_name ) . ',</p>';
$new_booking_customer_header .= '<p style="margin:0px">' . esc_html__( 'Just to let you know — we have received your booking', 'bookster' ) . '#' . esc_attr( $appt->appointment_id ) . ',' . esc_html__( 'and it is now being processed', 'bookster' ) . ':</p>';
$new_booking_customer_header  = apply_filters( 'bookster_new_booking_customer_header', $new_booking_customer_header, $customer, $appt );

// Styles
$mail_wrap   = 'font-size: 14px;max-width: 650px;color: #1f2937e0;position: relative;align-items: stretch;gap: 0px;overscroll-behavior: none;border-radius: 5px;border-style: solid;border-color: #E5E7EB;margin: auto;';
$header_wrap = 'padding-left: 20px;padding-right: 20px;border-bottom: 1px solid #e5e5e5;font-weight: 500; font-size: 19px;color: #2563EB;';
$body_wrap   = 'padding: 20px;';

$divider  = 'margin-top: 15px;margin-bottom: 15px;border-width: 0px;border-top-width: 1px;border-style: solid;border-color: #ccd0d4;';
$el_value = 'width: 50%;text-align: right;';

$title_wrap = 'padding-top: 10px;text-align: center;';
$title_des  = 'margin-bottom: 30px;text-align: left;';
$title_el   = 'margin: 0px;font-size: 19px;line-height: 5px;font-weight: 500;';

$service_name = 'margin-bottom: 5px;font-size: 16px;';
$service_time = 'font-size: 14px;color: #2563EB;';

$customer_el    = 'display: flex;width: 100%;align-items: center;justify-content: space-between;margin-bottom: 10px';
$customer_label = 'font-size: 14px;text-transform: uppercase;color: #9CA3AF;width:50%';

$cost_wrap       = 'margin-top: 10px;border-width: 0px;border-top-width: 1px;border-style: solid;border-color: #ccd0d4;';
$cost_wrap_label = 'margin-bottom: 0px;margin-top: 20px;font-size: 14px;text-transform: uppercase;color: #9CA3AF;';

$content_wrap = 'border-width: 0px;border-style: solid;border-color: #ccd0d4;padding-top: 10px;font-size: 14px;';

$content_el_li = 'display: flex;';
$content_el    = 'display: flex;width: 100%;align-items: center;justify-content: space-between;margin-bottom: 10px;';
$content_label = 'width:50%;';

$payment_wrap  = 'display: flex;align-items: center;justify-content: space-between;';
$payment_label = 'width: 50%;font-size: 14px; text-transform: uppercase;color: #9CA3AF;';

$total_wrap  = 'font-size: 17px;font-weight: 700;display: flex;width: 100%;justify-content: space-between;margin-top: 10px;margin-bottom: 20px;';
$total_label = 'font-weight: 500;width: 50%;';

?>

<div style="<?php echo esc_attr( $mail_wrap ); ?>">
    <div style="<?php echo esc_attr( $header_wrap ); ?>">
        <p><?php echo esc_html__( 'Thank you for your booking', 'bookster' ); ?></p>
    </div>

    <div style="<?php echo esc_attr( $body_wrap ); ?>">
        <div style="<?php echo esc_attr( $title_wrap ); ?>">
            <div style="<?php echo esc_attr( $title_des ); ?>">
                <?php echo wp_kses_post( $new_booking_customer_header ); ?>
            </div>
            <h3 style="<?php echo esc_attr( $title_el ); ?>">
                <?php echo esc_html__( 'Booking', 'bookster' ); ?> #<?php echo esc_attr( $appt->appointment_id ); ?>
            </h3>
        </div>

        <div style="<?php echo esc_attr( $content_wrap ); ?>">
            <div>
                <h4 style="<?php echo esc_attr( $service_name ); ?>"><?php echo esc_attr( $appt->service->name ); ?>
                </h4>
                <p style="<?php echo esc_attr( $service_time ); ?>">09-29-2023 - 12:15 PM</p>
                <div style="<?php echo esc_attr( $divider ); ?>"></div>
                <div style="<?php echo esc_attr( $customer_el ); ?>">
                    <div style="<?php echo esc_attr( $customer_label ); ?>">
                        <?php echo esc_html__( 'Customer', 'bookster' ); ?></div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">
                        <?php echo esc_attr( $customer->first_name ); ?>
                        <?php echo esc_attr( $customer->last_name ); ?>
                    </div>
                </div>
                <div style="<?php echo esc_attr( $customer_el ); ?>">
                    <div style="<?php echo esc_attr( $customer_label ); ?>">
                        <?php echo esc_html__( 'Agent', 'bookster' ); ?></div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">
                        <?php echo esc_attr( $appt->agents[0]->first_name ); ?>
                        <?php echo esc_attr( $appt->agents[0]->last_name ); ?></div>
                </div>
                <div style="<?php echo esc_attr( $payment_wrap ); ?>">
                    <div style="<?php echo esc_attr( $payment_label ); ?>">
                        <?php echo esc_html__( 'Payment methods', 'bookster' ); ?>:</div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">
                        <?php
                        if ( null === $transaction ) {
                            echo esc_html__( 'Will Pay locally', 'bookster' );
                        } else {
                            echo esc_html__( 'Paid online', 'bookster' );
                        }
                        ?>
                    </div>
                </div>
            </div>
            <div style="<?php echo esc_attr( $cost_wrap ); ?>">
                <div style="<?php echo esc_attr( $total_wrap ); ?>">
                    <div style="<?php echo esc_attr( $total_label ); ?>">
                        <?php echo esc_html__( 'Total', 'bookster' ); ?></div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">$<?php echo esc_attr( $appt->total_amount ); ?>
                    </div>
                </div>
                <div><?php echo esc_html__( 'Thanks for using our service!', 'bookster' ); ?></div>
            </div>
        </div>
    </div>
</div>