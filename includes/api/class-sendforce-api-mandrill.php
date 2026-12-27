<?php
/**
 * Mandrill (Mailchimp Transactional) API mailer.
 *
 * Mandrill passes the API key in the JSON body, not as a header.
 *
 * @see https://mailchimp.com/developer/transactional/api/messages/send-new-message/
 * @package SendForce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SendForce_API_Mandrill
 */
class SendForce_API_Mandrill extends SendForce_API_Mailer {

	/**
	 * This provider places wp_mail()'s $embeds as inline images.
	 *
	 * @var bool
	 */
	protected $inline_images = true;

	/** @inheritDoc */
	public function get_name() {
		return 'Mandrill';
	}

	/** @inheritDoc */
	public function send( $to, $subject, $message, $headers = '', $attachments = array() ) {
		$parsed     = $this->parse_headers( $headers );
		$recipients = $this->normalize_to( $to );

		$content_type = 'text/html' === $parsed['content_type'] ? 'text/html' : 'text/plain';

		// Build recipient list with type.
		$to_list = array_map( function ( $email ) {
			return $this->addr_obj( $email ) + array( 'type' => 'to' );
		}, $recipients );

		if ( ! empty( $parsed['cc'] ) ) {
			foreach ( $parsed['cc'] as $cc ) {
				$to_list[] = array(
					'email' => $this->addr_email( $cc ),
					'type'  => 'cc',
				);
			}
		}

		if ( ! empty( $parsed['bcc'] ) ) {
			foreach ( $parsed['bcc'] as $bcc ) {
				$to_list[] = array(
					'email' => $this->addr_email( $bcc ),
					'type'  => 'bcc',
				);
			}
		}

		$msg = array(
			'from_email' => $this->get_from_email(),
			'from_name'  => $this->get_from_name(),
			'to'         => $to_list,
			'subject'    => $subject,
		);

		if ( 'text/html' === $content_type ) {
			$msg['html'] = $message;
			$plain_alt = $this->get_plain_text_alt( $message, $parsed );
			if ( null !== $plain_alt ) {
				$msg['text'] = $plain_alt;
			}
		} else {
			$msg['text'] = $message;
		}

		if ( ! empty( $parsed['reply_to'] ) ) {
			$msg['headers'] = array(
				'Reply-To' => $parsed['reply_to'],
			);
		}

		foreach ( $this->custom_headers( $parsed ) as $hname => $hvalue ) {
			$msg['headers'][ $hname ] = $hvalue;
		}

		// Inline images: the name is the Content-ID the HTML refers to.
		foreach ( $this->inline_embeds() as $image ) {
			$msg['images'][] = array(
				'type'    => $image['mime'],
				'name'    => $image['cid'],
				'content' => $image['content_b64'],
			);
		}

		// Mandrill attachments[]: {type, name, content (base64)}.
		$prepared = $this->prepare_attachments( $attachments );
		if ( ! empty( $prepared ) ) {
			$msg['attachments'] = array_map(
				function ( $a ) {
					return array(
						'type'    => $a['mime'],
						'name'    => $a['filename'],
						'content' => $a['content_b64'],
					);
				},
				$prepared
			);
		}

		// Mandrill uses API key in the request body, not as a header.
		$body = array(
			'key'     => $this->get_api_key(),
			'message' => $msg,
		);

		$response = $this->make_request(
			'https://mandrillapp.com/api/1.0/messages/send.json',
			array(
				'Content-Type' => 'application/json',
			),
			$body
		);

		if ( ! $this->is_success( $response ) ) {
			return false;
		}

		// Mandrill answers HTTP 200 even when it refuses the email, and reports
		// the outcome per recipient. Counting that as sent hid the failure and
		// skipped the retry and the fallback connection.
		$results = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $results ) && $results ) {
			$accepted = 0;
			foreach ( $results as $result ) {
				if ( ! is_array( $result ) || ! in_array( $result['status'] ?? '', array( 'rejected', 'invalid' ), true ) ) {
					++$accepted;
				}
			}
			return $accepted > 0;
		}

		return true;
	}
}
