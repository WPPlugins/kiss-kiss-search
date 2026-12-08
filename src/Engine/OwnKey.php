<?php
/**
 * The merchant's own key: any OpenAI-compatible chat completions API (OpenAI, OpenRouter, Groq, Mistral, Ollama).
 *
 * @package Vscm\KissKissSearch
 */

declare(strict_types = 1);

namespace Vscm\KissKissSearch\Engine;

use Vscm\KissKissSearch\Planner;

defined( 'ABSPATH' ) || exit;

/**
 * Calls `<base>/chat/completions` with the merchant's key and asks for a JSON object.
 */
final class OwnKey implements Engine {

	/**
	 * Configure it.
	 *
	 * @param string $base    The API's base URL, ending in /v1, as the merchant's provider gives it.
	 * @param string $key     The merchant's key; may be empty for a local server.
	 * @param string $model   The model's name.
	 * @param int    $timeout Seconds.
	 */
	public function __construct( private string $base, private string $key, private string $model, private int $timeout = 20 ) {}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $context From Planner::context().
	 * @return array<string, mixed>
	 * @throws EngineError When no plan comes back.
	 */
	public function plan( array $context ): array {
		if ( '' === $this->base || '' === $this->model ) {
			throw new EngineError( 'config', 'The API address or model is not set' );
		}
		$headers = array( 'Content-Type' => 'application/json' );
		if ( '' !== $this->key ) {
			$headers['Authorization'] = 'Bearer ' . $this->key;
		}
		$response = wp_remote_post(
			rtrim( $this->base, '/' ) . '/chat/completions',
			array(
				'timeout' => $this->timeout,
				'headers' => $headers,
				'body'    => (string) wp_json_encode(
					array(
						'model'           => $this->model,
						'temperature'     => 0,
						'max_tokens'      => 512,
						'response_format' => array( 'type' => 'json_object' ),
						'messages'        => array(
							array(
								'role'    => 'system',
								'content' => Planner::SYSTEM_PROMPT,
							),
							array(
								'role'    => 'user',
								'content' => Planner::prompt( $context ),
							),
						),
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			throw new EngineError( 'transport', esc_html( $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status ) {
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : 'HTTP ' . $status;
			throw new EngineError( (string) (int) $status, esc_html( $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- an integer status code.
		}
		$content = is_array( $data ) ? ( $data['choices'][0]['message']['content'] ?? null ) : null;
		$plan    = is_string( $content ) ? json_decode( self::unfence( $content ), true ) : null;
		if ( ! is_array( $plan ) ) {
			throw new EngineError( 'bad_response', 'The model did not answer a JSON object' );
		}

		return $plan;
	}

	/**
	 * Some models wrap JSON in a code fence even when asked not to.
	 *
	 * @param string $text The model's text.
	 * @return string
	 */
	private static function unfence( string $text ): string {
		$text = trim( $text );
		if ( preg_match( '/^```(?:json)?\s*(.*?)\s*```$/s', $text, $m ) ) {
			return $m[1];
		}

		return $text;
	}
}
