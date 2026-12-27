<?php
/**
 * SocketLabs API mailer.
 *
 * @see https://help.socketlabs.com/docs/email/v2/injection-api
 * @package SendForce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SendForce_API_Socketlabs
 */
class SendForce_API_Socketlabs extends SendForce_API_Mailer {

	/**
	 * This provider places wp_mail()'s $embeds as inline images.
	 *
	 * @var bool
	 */
	protected $inline_images = true;

	/** @inheritDoc */
	public function get_name() {
		return 'SocketLabs';
	}

	/** @inheritDoc */
	public function send( $to, $subject, $message, $headers = '', $attachments = array() ) {
		$parsed     = $this->parse_headers( $headers );
		$recipients = $this->normalize_to( $to );
		$server_id  = $this->settings['socketlabs_server_id'] ?? '';

		if ( empty( $server_id ) ) {
			return false;
		}

		$msg = array(
			'to'      => array_map( function ( $email ) {
				return $this->addr_obj( $email, 'emailAddress', 'friendlyName' );
			}, $recipients ),
			'from'    => array(
				'emailAddress' => $this->get_from_email(),
				'friendlyName' => $this->get_from_name(),
			),
			'subject' => $subject,
		);

		if ( 'text/html' === $parsed['content_type'] ) {
			$msg['htmlBody'] = $message;
			$plain_alt = $this->get_plain_text_alt( $message, $parsed );
			if ( null !== $plain_alt ) {
				$msg['textBody'] = $plain_alt;
			}
		} else {
			$msg['textBody'] = $message;
		}

		if ( ! empty( $parsed['cc'] ) ) {
			$msg['cc'] = array_map( function ( $email ) {
				return $this->addr_obj( $email, 'emailAddress', 'friendlyName' );
			}, $parsed['cc'] );
		}

		if ( ! empty( $parsed['bcc'] ) ) {
			$msg['bcc'] = array_map( function ( $email ) {
				return $this->addr_obj( $email, 'emailAddress', 'friendlyName' );
			}, $parsed['bcc'] );
		}

		if ( ! empty( $parsed['reply_to'] ) ) {
			$msg['replyTo'] = $this->addr_obj( $parsed['reply_to'], 'emailAddress', 'friendlyName' );
		}

		// SocketLabs attachments[]: {name, contentType, content (base64)}.
		$prepared = $this->prepare_attachments( $attachments );
		if ( ! empty( $prepared ) ) {
			$msg['attachments'] = array_map(
				function ( $a ) {
					return array(
						'name'        => $a['filename'],
						'contentType' => $a['mime'],
						'content'     => $a['content_b64'],
					);
				},
				$prepared
			);
		}

		foreach ( $this->inline_embeds() as $image ) {
			$msg['attachments'][] = array(
				'name'        => $image['filename'],
				'contentType' => $image['mime'],
				'content'     => $image['content_b64'],
				'contentId'   => $image['cid'],
			);
		}

		$custom = $this->custom_headers( $parsed );
		if ( $custom ) {
			$msg['customHeaders'] = $this->header_pairs( $custom );
		}

		$body = array(
			'serverId' => intval( $server_id ),
			'apiKey'   => $this->get_api_key(),
			'messages' => array( $msg ),
		);

		$response = $this->make_request(
			'https://inject.socketlabs.com/api/v1/email',
			array( 'Content-Type' => 'application/json' ),
			$body
		);

		if ( ! $this->is_success( $response ) ) {
			return false;
		}

		// SocketLabs reports the outcome in the body: an ErrorCode for the
		// request, one per message, and the addresses it refused. Anything but
		// Success/Warning means nothing was sent; Warning means part of it was
		// refused, so look at the message. Key case varies in their replies.
		$result = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $result ) ) {
			return true;
		}
		$result = array_change_key_case( $result, CASE_LOWER );
		$code   = strtolower( (string) ( $result['errorcode'] ?? 'success' ) );
		if ( ! in_array( $code, array( '', 'success', 'warning' ), true ) ) {
			return false;
		}
		$messages = isset( $result['messageresults'] ) && is_array( $result['messageresults'] ) ? $result['messageresults'] : array();
		$first    = isset( $messages[0] ) && is_array( $messages[0] ) ? array_change_key_case( $messages[0], CASE_LOWER ) : array();
		$msg_code = strtolower( (string) ( $first['errorcode'] ?? '' ) );
		if ( ! in_array( $msg_code, array( '', 'success', 'warning' ), true ) ) {
			return false;
		}
		// Every recipient refused: nothing went out.
		$refused = 0;
		foreach ( isset( $first['addressresults'] ) && is_array( $first['addressresults'] ) ? $first['addressresults'] : array() as $address ) {
			$address = is_array( $address ) ? array_change_key_case( $address, CASE_LOWER ) : array();
			if ( empty( $address['accepted'] ) ) {
				++$refused;
			}
		}
		$total = count( $recipients ) + count( $parsed['cc'] ) + count( $parsed['bcc'] );
		if ( $refused > 0 && $refused >= $total ) {
			return false;
		}

		return true;
	}
}
