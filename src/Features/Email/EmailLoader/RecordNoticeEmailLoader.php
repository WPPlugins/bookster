<?php
namespace Bookster\Features\Email\EmailLoader;

use Bookster\Features\Email\EmailLoader;
use Bookster\Features\Email\DTOs\GeneralOptions;
use Bookster\Features\Email\DTOs\TemplateOptions;
use Bookster\Features\Notice\NoticeRenderer;
use Bookster\Features\Notice\Data\Variables;

/**
 * A notice email about a record with no bookings, such as a package purchase: the notice's text filled
 * from item values, in the same look as the booking notices, with no booking details under it.
 */
class RecordNoticeEmailLoader implements EmailLoader {

    /** @var GeneralOptions */
    public $general_options;
    /** @var TemplateOptions */
    public $template_options;

    /** @var string[] */
    protected $recipients;
    /** @var array */
    protected $headers;

    /**
     * @param GeneralOptions  $general_options
     * @param TemplateOptions $template_options
     * @param string[]        $recipients
     * @param array           $values           Item values by item id, the `site` item's among them.
     */
    public function __construct( $general_options, $template_options, array $recipients, array $values ) {
        $this->general_options  = $general_options;
        $this->template_options = $template_options;
        $this->recipients       = $recipients;
        $this->headers          = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $general_options->sender_name . ' <' . $general_options->sender_email . '>',
            'Reply-To: ' . $general_options->sender_email,
        ];

        $html                               = NoticeRenderer::tags_of( $values, Variables::CHANNEL_EMAIL );
        $text                               = Variables::tag_values( $values, Variables::CHANNEL_EMAIL, Variables::FORM_TEXT );
        $this->template_options->subject    = NoticeRenderer::render( (string) $template_options->subject, $text, false );
        $this->template_options->heading    = NoticeRenderer::render( (string) $template_options->heading, $text, true );
        $this->template_options->message    = NoticeRenderer::render( (string) $template_options->message, $html, true );
        $this->general_options->mail_footer = NoticeRenderer::render( (string) $general_options->mail_footer, $html, true );
    }

    public function get_recipients(): array {
        return $this->recipients;
    }

    public function get_subject(): string {
        return $this->template_options->subject;
    }

    public function get_headers(): array {
        return $this->headers;
    }

    public function get_message(): string {
        $level = ob_get_level();
        ob_start();
        try {
            require BOOKSTER_PLUGIN_PATH . 'templates/emails/record-notification.php';
        } catch ( \Throwable $ex ) {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
            throw $ex;
        }
        return ob_get_clean();
    }

    /**
     * @param string $input
     */
    protected function print_text_input( $input ) {
        echo wp_kses_post( wptexturize( $input ) );
    }

    /**
     * @param string $input
     */
    protected function print_textarea_input( $input ) {
        $input = wpautop( wptexturize( $input ) );
        $input = str_replace( '<p>', '<p style="margin: 0 0 16px; color: inherit; font-size: inherit; font-weight: inherit;">', $input );
        echo wp_kses_post( $input );
    }
}
