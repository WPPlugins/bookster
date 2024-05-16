<?php
defined( 'ABSPATH' ) || exit;

// Styles
$mail_wrap    = 'padding: 20px; background: #f5f5f5';
$mail_inner   = 'max-width: 650px;margin: auto;';
$body_wrap    = 'font-size: 14px;color: #1f2937e0;position: relative;align-items: stretch;gap: 0px;overscroll-behavior: none;border-radius: 5px;border-style: solid;border-color: #E5E7EB; background: #ffffff';
$header_wrap  = 'padding: 16px 20px;border-bottom: 1px solid #e5e5e5;font-weight: 500; font-size: 19px;background: #2563EB; color: #ffffff; border-radius: 5px 5px 0 0';
$content_wrap = 'padding: 20px;';

$footer_wrap = 'margin-top: 10px;';

?>
<div style="<?php echo esc_attr( $mail_wrap ); ?>">
    <div style="<?php echo esc_attr( $mail_inner ); ?>">
        <div style="<?php echo esc_attr( $body_wrap ); ?>">
            <div style="<?php echo esc_attr( $header_wrap ); ?>">
                {header}
            </div>

            <div style="<?php echo esc_attr( $content_wrap ); ?>">
                {content}
            </div>
        </div>
        <div style="<?php echo esc_attr( $footer_wrap ); ?>">
            {footer}
        </div>
    </div>
</div>