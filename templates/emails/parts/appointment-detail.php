<?php
defined( 'ABSPATH' ) || exit;

/**
 * @var \Bookster\Models\AppointmentModel $appt
 * @var \Bookster\Models\TransactionModel|null $transaction
 * @var \Bookster\Models\CustomerModel $customer
 */

// style
$title_el     = 'margin-top: 15px; margin-bottom: 15px;font-size: 20px;font-weight: 700; color: #2563eb;text-align: center';
$service_name = 'margin-bottom: 5px;font-size: 16px;';
$service_time = 'font-size: 14px;color: #2563EB; margin-bottom: 15px';

$row         = 'display: flex;';
$col_label   = 'margin-right: 10px;width: 50%';
$col_content = 'width: 50%; text-align: right; font-weight: 600';

$col_customer = 'margin-right: 10px;width: 50%';
$col_agent    = 'width: 50%; padding-left: 10px; border-left: 1px dashed #ccd0d4; text-align: right';
$label        = 'font-size: 14px;color: #9CA3AF;';
$content      = 'font-weight: 600; font-size: 16px';

$title_detail       = 'font-weight: 600; font-size: 16px; margin-top: 10px; margin-bottom: 5px; text-align: center; position: relative;';
$title_detail_line  = 'position: absolute; width: 100%; height: 1px; background: #ccd0d4; left: 0; top: 50%; z-index: 1;';
$title_detail_inner = 'display: inline-block; padding-left: 10px; padding-right: 10px; position: relative; z-index: 2; background: #ffffff';

$payment_wrap = 'display: flex;align-items: center;margin-bottom: 10px; margin-top: 10px; padding: 10px; background: #f5f5f5';
?>
<h3 style="<?php echo esc_attr( $title_el ); ?>">
    <?php echo esc_html__( 'Booking', 'bookster' ); ?> #{appointment_id}
</h3>
<div>
    <h4 style="<?php echo esc_attr( $service_name ); ?>">{service_name}
    </h4>
    <p style="<?php echo esc_attr( $service_time ); ?>">{book_time}</p>
    <div style="<?php echo esc_attr( $row ); ?>">
        <div style="<?php echo esc_attr( $col_customer ); ?>">
            <div style="<?php echo esc_attr( $label ); ?>">
                <?php echo esc_html__( 'Customer', 'bookster' ); ?>:
            </div>
            <div style="<?php echo esc_attr( $content ); ?>">
                {customer_firstname} {customer_lastname}
            </div>
        </div>
        <div style="<?php echo esc_attr( $col_agent ); ?>">
            <div style="<?php echo esc_attr( $label ); ?>">
                <?php echo esc_html__( 'Agent', 'bookster' ); ?>:
            </div>
            <div style="<?php echo esc_attr( $content ); ?>">
                {agent_firstname} {agent_lastname}
            </div>
        </div>
    </div>
    <div style="<?php echo esc_attr( $title_detail ); ?>">
        <div style="<?php echo esc_attr( $title_detail_line ); ?>"></div><span
            style="<?php echo esc_attr( $title_detail_inner ); ?>"><?php echo esc_html__( 'Booking detail', 'bookster' ); ?></span>
    </div>
    {booking_details}
</div>