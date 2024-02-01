<?php
defined( 'ABSPATH' ) || exit;

$line       = 'margin-top: 15px;margin-bottom: 15px;border-width: 0px;border-top-width: 1px;border-style: solid;border-color: #ccd0d4;';
$padding_0  = 'padding: 0;';
$padding_20 = 'padding: 20px;';
$el_value   = 'width: 50%;text-align: right;';

$mail_wrap   = 'font-size: 14px;max-width: 650px;color: #1f2937e0;position: relative;align-items: stretch;gap: 0px;overscroll-behavior: none;border-radius: 5px;border-style: solid;border-color: #E5E7EB;margin: auto;';
$header_wrap = 'padding-left: 20px;padding-right: 20px;';
$header_comp = 'border-bottom: 1px solid #e5e5e5;font-weight: 500; font-size: 19px;color: #2563EB;';

$title_wrap = 'padding-top: 10px;text-align: center;';
$title_des  = 'margin:0px;margin-bottom: 20px;';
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

$appt = $params;
?>

<div style="<?php echo esc_attr( $mail_wrap ); ?>">
    <div style="<?php echo esc_attr( $header_wrap ); ?>">
        <div style="<?php echo esc_attr( $header_comp ); ?>">
            <p><?php echo esc_html__( 'Booking Canceled', 'bookster' ); ?>: #<?php echo esc_attr( $appt->appointment_id ); ?></p>
        </div>
    </div>
    <div style="<?php echo esc_attr( $padding_20 ); ?>">
        <div style="<?php echo esc_attr( $title_wrap ); ?>">
            <p style="<?php echo esc_attr( $title_des ); ?>">
                <?php echo esc_html__( 'Notification to let you know - order', 'bookster' ); ?> #<?php echo esc_attr( $appt->appointment_id ); ?> <?php echo esc_html__( 'belonging to', 'bookster' ); ?> <?php echo esc_attr( $appt->customers[0]->first_name ); ?> <?php echo esc_attr( $appt->customers[0]->last_name ); ?> <?php echo esc_html__( 'has been canceled', 'bookster' ); ?>:
            </p>
            <h3 style="<?php echo esc_attr( $title_el ); ?>">
                [<?php echo esc_html__( 'Booking', 'bookster' ); ?> #<?php echo esc_attr( $appt->appointment_id ); ?>>] (September 28, 2023)
            </h3>
        </div>
        <div style="<?php echo esc_attr( $content_wrap ); ?>">
            <div>
                <h4 style="<?php echo esc_attr( $service_name ); ?>"><?php echo esc_attr( $appt->service->name ); ?></h4>
                <p style="<?php echo esc_attr( $service_time ); ?>">09-29-2023 - 12:15 PM</p>
                <div style="<?php echo esc_attr( $line ); ?>"></div>
                <div style="<?php echo esc_attr( $customer_el ); ?>">
                    <div style="<?php echo esc_attr( $customer_label ); ?>"><?php echo esc_html__( 'Customer', 'bookster' ); ?></div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">
                        <?php echo esc_attr( $appt->customers[0]->first_name ); ?> - <?php echo esc_attr( $appt->customers[0]->last_name ); ?>
                    </div>
                </div>
                <div style="<?php echo esc_attr( $customer_el ); ?>">
                    <div style="<?php echo esc_attr( $customer_label ); ?>"><?php echo esc_html__( 'Agent', 'bookster' ); ?></div>
                    <div style="<?php echo esc_attr( $el_value ); ?>"><?php echo esc_attr( $appt->agents[0]->first_name ); ?> <?php echo esc_attr( $appt->agents[0]->last_name ); ?></div>
                </div>
            </div>
            <div style="<?php echo esc_attr( $cost_wrap ); ?>">
                <p style="<?php echo esc_attr( $cost_wrap_label ); ?>">
                    <?php echo esc_html__( 'COST BREAKDOWN', 'bookster' ); ?>
                </p>
                <div>
                    <ul style="<?php echo esc_attr( $padding_0 ); ?>">
                        <li style="<?php echo esc_attr( $content_el_li ); ?>">
                            <div style="<?php echo esc_attr( $content_el ); ?>">
                                <div style="<?php echo esc_attr( $content_label ); ?>"><?php echo esc_html__( 'Sales Tax', 'bookster' ); ?> (7.40%)</div>
                                <div style="<?php echo esc_attr( $el_value ); ?>">$2.22</div>
                            </div>
                        </li>
                        <li style="<?php echo esc_attr( $content_el_li ); ?>">
                            <div style="<?php echo esc_attr( $content_el ); ?>">
                                <div style="<?php echo esc_attr( $content_label ); ?>"><?php echo esc_html__( 'Payments and Credits', 'bookster' ); ?></div>
                                <div style="<?php echo esc_attr( $el_value ); ?>">$30.00</div>
                            </div>
                        </li>
                    </ul>
                </div>
                <div style="<?php echo esc_attr( $payment_wrap ); ?>">
                    <div style="<?php echo esc_attr( $payment_label ); ?>"><?php echo esc_html__( 'Payment methods', 'bookster' ); ?>:</div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">Pay local</div>
                </div>
                <div style="<?php echo esc_attr( $line ); ?>"></div>
                <div style="<?php echo esc_attr( $total_wrap ); ?>">
                    <div style="<?php echo esc_attr( $total_label ); ?>"><?php echo esc_html__( 'Total', 'bookster' ); ?></div>
                    <div style="<?php echo esc_attr( $el_value ); ?>">$<?php echo esc_attr( $appt->price ); ?></div>
                </div>
                <div><?php echo esc_html__( 'Thanks for reading.', 'bookster' ); ?></div>
            </div>
        </div>
    </div>
</div>


