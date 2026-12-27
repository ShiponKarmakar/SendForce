<?php
/**
 * SMTP2GO API mailer.
 *
 * @see https://developers.smtp2go.com/docs/send-an-email
 * @package SendForce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SendForce_API_SMTP2GO
 */
class SendForce_API_SMTP2GO extends SendForce_API_Mailer {

	/**
	 * This provider places wp_mail()'s $embeds as inline images.
	 *
	 * @var bool
	 */
	protected $inline_images = true;

	/** @inheritDoc */
	public function get_name() {
		return 'SMTP2GO';
	}

	/** @inheritDoc */
	public function send( $to, $subject, $message, $headers = '', $attachments = array() ) {
		$parsed     = $this->parse_headers( $headers );
		$recipients = $this->normalize_to( $to );

		$body = array(
			'api_key' => $this->get_api_key(),
			'sender'  => $this->from_address(),
			'to'      => $recipients,
			'subject' => $subject,
		);

		if ( 'text/html' === $parsed['content_type'] ) {
			$body['html_body'] = $message;
			$plain_alt = $this->get_plain_text_alt( $message, $parsed );
			if ( null !== $plain_alt ) {
				$body['text_body'] = $plain_alt;
			}
		} else {
			$body['text_body'] = $message;
		}

		if ( ! empty( $parsed['cc'] ) ) {
			$body['cc'] = $parsed['cc'];
		}
		if ( ! empty( $parsed['bcc'] ) ) {
			$body['bcc'] = $parsed['bcc'];
		}

		if ( ! empty( $parsed['reply_to'] ) ) {
			$body['custom_headers'] = array(
				array(
					'header' => 'Reply-To',
					'value'  => $parsed['reply_to'],
				),
			);
		}

		foreach ( $this->custom_headers( $parsed ) as $hname => $hvalue ) {
			$body['custom_headers'][] = array(
				'header' => $hname,
				'value'  => $hvalue,
			);
		}

		// SMTP2GO attachments[]: {filename, fileblob (base64), mimetype}.
		$prepared = $this->prepare_attachments( $attachments );
		if ( ! empty( $prepared ) ) {
			$body['attachments'] = array_map(
				function ( $a ) {
					return array(
						'filename' => $a['filename'],
						'fileblob' => $a['content_b64'],
						'mimetype' => $a['mime'],
					);
				},
				$prepared
			);
		}

		// Inline images: SMTP2GO matches cid:… in the HTML against the file
		// name of an "inlines" entry, so the Content-ID is sent as the name.
		foreach ( $this->inline_embeds() as $image ) {
			$body['inlines'][] = array(
				'filename' => $image['cid'],
				'fileblob' => $image['content_b64'],
				'mimetype' => $image['mime'],
			);
		}

		$response = $this->make_request(
			'https://api.smtp2go.com/v3/email/send',
			array( 'Content-Type' => 'application/json' ),
			$body
		);

		if ( ! $this->is_success( $response ) ) {
			return false;
		}

		// SMTP2GO answers "200 OK even if there are errors in the response":
		// an error object, or a count of recipients it took and refused.
		// Counting that as sent hid the failure and skipped the retry and the
		// fallback connection.
		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $result ) && isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		if ( ! empty( $data['error'] ) || ! empty( $data['error_code'] ) ) {
			return false;
		}
		if ( isset( $data['succeeded'], $data['failed'] ) && 0 === (int) $data['succeeded'] && (int) $data['failed'] > 0 ) {
			return false;
		}

		return true;
	}
}
