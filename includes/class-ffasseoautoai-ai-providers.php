<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface FFASSEOAUTOAI_AI_Provider_Interface {
    public function get_id();

    public function is_available();

    public function generate_structured( $task, array $context, array $schema );
}

abstract class FFASSEOAUTOAI_AI_Provider_Base implements FFASSEOAUTOAI_AI_Provider_Interface {

    protected $settings;

    public function __construct( array $settings ) {
        $this->settings = $settings;
    }

    protected function decode_structured_text( $generated ) {
        $generated = trim( (string) $generated );
        $generated = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $generated );
        $decoded   = json_decode( $generated, true );
        if ( ! is_array( $decoded ) ) {
            return new WP_Error( 'ffasseoautoai_ai_invalid_json', __( 'The AI response was not valid structured JSON.', 'ffas-seo-auto-ai' ) );
        }
        return $decoded;
    }

    protected function response_error( $response, $provider_label ) {
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $status = wp_remote_retrieve_response_code( $response );
        $body   = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( $status >= 200 && $status < 300 ) {
            return false;
        }

        $message = '';
        if ( is_array( $body ) ) {
            if ( ! empty( $body['error']['message'] ) ) {
                $message = $body['error']['message'];
            } elseif ( ! empty( $body['error'] ) && is_string( $body['error'] ) ) {
                $message = $body['error'];
            } elseif ( ! empty( $body['message'] ) ) {
                $message = $body['message'];
            }
        }
        if ( '' === $message ) {
            /* translators: %s: AI provider display name. */
            $message = sprintf( __( '%s returned an unsuccessful response.', 'ffas-seo-auto-ai' ), $provider_label );
        }

        return new WP_Error( 'ffasseoautoai_ai_provider_error', sanitize_text_field( $message ) );
    }
}

class FFASSEOAUTOAI_AI_Ollama_Provider extends FFASSEOAUTOAI_AI_Provider_Base {

    public function get_id() {
        return 'ollama';
    }

    public function is_available() {
        return ! empty( $this->settings['endpoint'] ) && ! empty( $this->settings['model'] );
    }

    public function generate_structured( $task, array $context, array $schema ) {
        if ( ! $this->is_available() ) {
            return new WP_Error( 'ffasseoautoai_ai_not_configured', __( 'Configure the Ollama endpoint and model first.', 'ffas-seo-auto-ai' ) );
        }

        $endpoint = FFASSEOAUTOAI_AI_Helper::validate_ollama_endpoint( $this->settings['endpoint'] );
        if ( is_wp_error( $endpoint ) ) {
            return $endpoint;
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'redirection' => 0,
                'timeout' => 60,
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode(
                    array(
                        'model'   => $this->settings['model'],
                        'prompt'  => FFASSEOAUTOAI_AI_Helper::build_prompt( $task, $context, $schema ),
                        'stream'  => false,
                        'format'  => 'json',
                        'options' => array( 'temperature' => 0.2 ),
                    )
                ),
            )
        );
        $error = $this->response_error( $response, 'Ollama' );
        if ( $error ) {
            return $error;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $body ) || ! isset( $body['response'] ) ) {
            return new WP_Error( 'ffasseoautoai_ai_invalid_response', __( 'Ollama returned an invalid response.', 'ffas-seo-auto-ai' ) );
        }
        return $this->decode_structured_text( $body['response'] );
    }
}

class FFASSEOAUTOAI_AI_OpenAI_Compatible_Provider extends FFASSEOAUTOAI_AI_Provider_Base {

    public function get_id() {
        return isset( $this->settings['provider'] ) ? sanitize_key( $this->settings['provider'] ) : 'custom_openai';
    }

    public function is_available() {
        if ( empty( $this->settings['endpoint'] ) || empty( $this->settings['model'] ) ) {
            return false;
        }
        return empty( $this->settings['api_key_required'] ) || ! empty( $this->settings['api_key'] );
    }

    public function generate_structured( $task, array $context, array $schema ) {
        if ( ! $this->is_available() ) {
            return new WP_Error( 'ffasseoautoai_ai_not_configured', __( 'Configure the selected provider, model, and API key first.', 'ffas-seo-auto-ai' ) );
        }

        $endpoint = FFASSEOAUTOAI_AI_Helper::validate_provider_endpoint( $this->settings['endpoint'], $this->get_id() );
        if ( is_wp_error( $endpoint ) ) {
            return $endpoint;
        }

        $headers = array( 'Content-Type' => 'application/json' );
        if ( ! empty( $this->settings['api_key'] ) ) {
            $headers['Authorization'] = 'Bearer ' . $this->settings['api_key'];
        }
        if ( 'openrouter' === $this->get_id() ) {
            $headers['HTTP-Referer'] = home_url( '/' );
            $headers['X-Title']      = get_bloginfo( 'name' ) . ' - FFAS SEO Auto AI';
        }

        $body = array(
            'model'       => $this->settings['model'],
            'messages'    => array(
                array(
                    'role'    => 'system',
                    'content' => __( 'Return only valid JSON matching the requested schema.', 'ffas-seo-auto-ai' ),
                ),
                array(
                    'role'    => 'user',
                    'content' => FFASSEOAUTOAI_AI_Helper::build_prompt( $task, $context, $schema ),
                ),
            ),
        );
        if ( ! empty( $this->settings['json_mode'] ) ) {
            $body['response_format'] = array( 'type' => 'json_object' );
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'redirection' => 0,
                'timeout' => 60,
                'headers' => $headers,
                'body'    => wp_json_encode( $body ),
            )
        );
        $error = $this->response_error( $response, $this->settings['provider_label'] );
        if ( $error ) {
            return $error;
        }

        $payload = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $payload ) || empty( $payload['choices'][0]['message']['content'] ) ) {
            return new WP_Error( 'ffasseoautoai_ai_invalid_response', __( 'The selected AI provider returned an invalid response.', 'ffas-seo-auto-ai' ) );
        }
        return $this->decode_structured_text( $payload['choices'][0]['message']['content'] );
    }
}

class FFASSEOAUTOAI_AI_Gemini_Provider extends FFASSEOAUTOAI_AI_Provider_Base {

    public function get_id() {
        return 'gemini';
    }

    public function is_available() {
        return ! empty( $this->settings['api_key'] ) && ! empty( $this->settings['model'] );
    }

    public function generate_structured( $task, array $context, array $schema ) {
        if ( ! $this->is_available() ) {
            return new WP_Error( 'ffasseoautoai_ai_not_configured', __( 'Configure the Gemini model and API key first.', 'ffas-seo-auto-ai' ) );
        }

        $model    = rawurlencode( $this->settings['model'] );
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';
        $response = wp_remote_post(
            $endpoint,
            array(
                'redirection' => 0,
                'timeout' => 60,
                'headers' => array(
                    'Content-Type'   => 'application/json',
                    'x-goog-api-key' => $this->settings['api_key'],
                ),
                'body'    => wp_json_encode(
                    array(
                        'contents' => array(
                            array(
                                'role'  => 'user',
                                'parts' => array(
                                    array( 'text' => FFASSEOAUTOAI_AI_Helper::build_prompt( $task, $context, $schema ) ),
                                ),
                            ),
                        ),
                        'generationConfig' => array(
                            'responseMimeType' => 'application/json',
                        ),
                    )
                ),
            )
        );
        $error = $this->response_error( $response, 'Google Gemini' );
        if ( $error ) {
            return $error;
        }

        $payload = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $payload ) || empty( $payload['candidates'][0]['content']['parts'][0]['text'] ) ) {
            return new WP_Error( 'ffasseoautoai_ai_invalid_response', __( 'Google Gemini returned an invalid or blocked response.', 'ffas-seo-auto-ai' ) );
        }
        return $this->decode_structured_text( $payload['candidates'][0]['content']['parts'][0]['text'] );
    }
}

class FFASSEOAUTOAI_AI_Anthropic_Provider extends FFASSEOAUTOAI_AI_Provider_Base {

    public function get_id() {
        return 'anthropic';
    }

    public function is_available() {
        return ! empty( $this->settings['api_key'] ) && ! empty( $this->settings['model'] );
    }

    public function generate_structured( $task, array $context, array $schema ) {
        if ( ! $this->is_available() ) {
            return new WP_Error( 'ffasseoautoai_ai_not_configured', __( 'Configure the Anthropic model and API key first.', 'ffas-seo-auto-ai' ) );
        }

        $response = wp_remote_post(
            'https://api.anthropic.com/v1/messages',
            array(
                'redirection' => 0,
                'timeout' => 60,
                'headers' => array(
                    'Content-Type'      => 'application/json',
                    'x-api-key'         => $this->settings['api_key'],
                    'anthropic-version' => '2023-06-01',
                ),
                'body'    => wp_json_encode(
                    array(
                        'model'      => $this->settings['model'],
                        'max_tokens' => 512,
                        'system'     => __( 'Return only valid JSON matching the requested schema.', 'ffas-seo-auto-ai' ),
                        'messages'   => array(
                            array(
                                'role'    => 'user',
                                'content' => FFASSEOAUTOAI_AI_Helper::build_prompt( $task, $context, $schema ),
                            ),
                        ),
                        'temperature' => 0.2,
                    )
                ),
            )
        );
        $error = $this->response_error( $response, 'Anthropic Claude' );
        if ( $error ) {
            return $error;
        }

        $payload = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $payload ) || empty( $payload['content'][0]['text'] ) ) {
            return new WP_Error( 'ffasseoautoai_ai_invalid_response', __( 'Anthropic Claude returned an invalid response.', 'ffas-seo-auto-ai' ) );
        }
        return $this->decode_structured_text( $payload['content'][0]['text'] );
    }
}
