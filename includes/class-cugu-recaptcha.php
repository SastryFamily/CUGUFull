<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CUGU_Recaptcha {

    /**
     * Verify a reCAPTCHA v3 token.
     * Returns true if verification passes OR if reCAPTCHA is not configured.
     * Returns false if the score is below threshold or verification fails.
     *
     * @param string $token  The token from the front-end grecaptcha.execute() call.
     * @param string $action The action name to verify (optional but recommended).
     * @return bool
     */
    public static function verify( $token, $action = '' ) {
        $secret = get_option( 'cugu_recaptcha_secret_key', '' );

        /* If not configured, let everything through */
        if ( empty( $secret ) ) return true;
        if ( empty( $token ) )  return false;

        $response = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', [
            'body'    => [
                'secret'   => $secret,
                'response' => $token,
            ],
            'timeout' => 10,
        ] );

        if ( is_wp_error( $response ) ) {
            cugu_log( 'error', null, 'reCAPTCHA verification request failed: ' . $response->get_error_message() );
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( empty( $body['success'] ) ) {
            cugu_log( 'error', null, 'reCAPTCHA verification failed', $body );
            return false;
        }

        /* Action check — if provided, must match */
        if ( $action && isset( $body['action'] ) && $body['action'] !== $action ) {
            cugu_log( 'error', null, 'reCAPTCHA action mismatch: expected ' . $action . ', got ' . $body['action'] );
            return false;
        }

        /* Score check */
        $threshold = (float) get_option( 'cugu_recaptcha_threshold', 0.5 );
        if ( isset( $body['score'] ) && $body['score'] < $threshold ) {
            cugu_log( 'error', null, 'reCAPTCHA score too low: ' . $body['score'] . ' (threshold: ' . $threshold . ')' );
            return false;
        }

        return true;
    }
}
