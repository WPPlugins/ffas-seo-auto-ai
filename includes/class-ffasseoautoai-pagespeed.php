<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_PageSpeed {

    public static function fetch( $url, $api_key, $strategy ) {
        $strategy = $strategy ? strtolower( $strategy ) : 'mobile';
        if ( ! in_array( $strategy, array( 'mobile', 'desktop' ), true ) ) {
            $strategy = 'mobile';
        }

        $params = array(
            'url'      => $url,
            'strategy' => $strategy,
            'key'      => $api_key,
        );

        $query = http_build_query( $params );
        foreach ( array( 'performance', 'accessibility', 'seo', 'best-practices' ) as $category ) {
            $query .= '&category=' . rawurlencode( $category );
        }

        $endpoint = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?' . $query;
        $response = wp_remote_get( $endpoint, array( 'timeout' => 25 ) );

        if ( is_wp_error( $response ) ) {
            return array( 'error' => $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code >= 400 ) {
            return array( 'error' => 'HTTP ' . $code );
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        if ( ! is_array( $data ) ) {
            return array( 'error' => __( 'Invalid PageSpeed response.', 'ffas-seo-auto-ai' ) );
        }

        $categories = isset( $data['lighthouseResult']['categories'] ) ? $data['lighthouseResult']['categories'] : array();
        $scores = array();
        foreach ( array( 'performance', 'accessibility', 'seo', 'best-practices' ) as $key ) {
            if ( isset( $categories[ $key ]['score'] ) ) {
                $scores[ $key ] = intval( round( $categories[ $key ]['score'] * 100 ) );
            }
        }

        return array(
            'strategy' => $strategy,
            'scores'   => $scores,
        );
    }
}
