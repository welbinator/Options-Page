<?php
/**
 * Plugin Name: Client Options
 * Plugin URI: 
 * Description: A plugin to manage client options like business hours and info, stored in a custom post type.
 * Version: 1.0.4
 * Author: 
 * Author URI: 
 * License: GPL-2.0-or-later
 * Text Domain: client-options
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'ClientOptions\Plugin' ) ) {

    /**
     * Main plugin class.
     *
     * @package ClientOptions
     */
    class Plugin {

        /**
         * Singleton instance.
         *
         * @var Plugin|null
         */
        private static $instance = null;

        /**
         * The ID of the options page post.
         *
         * @var int
         */
        private $options_post_id = 0;

        /**
         * Prefix for meta keys.
         *
         * @var string
         */
        private $meta_prefix = 'co_';

        /**
         * Custom post type slug.
         *
         * @var string
         */
        private $post_type = 'options_page';

        /**
         * Get the singleton instance.
         *
         * @return Plugin
         */
        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Constructor.
         */
        private function __construct() {
            $this->init();
        }

        /**
         * Initialize the plugin.
         */
        private function init() {
            add_action( 'init', array( $this, 'register_custom_post_type' ) );
            add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
            add_action( 'admin_post_co_save_settings', array( $this, 'save_settings' ) );

            register_activation_hook( __FILE__, array( $this, 'activate' ) );

            // Load the options post ID.
            $this->options_post_id = (int) get_option( 'co_options_post_id', 0 );
        }

        /**
         * Register the custom post type.
         */
        public function register_custom_post_type() {
            $labels = array(
                'name' => __( 'Options Pages', 'client-options' ),
                'singular_name' => __( 'Options Page', 'client-options' ),
            );

            $args = array(
                'labels' => $labels,
                'public' => false,
                'show_ui' => false,
                'show_in_menu' => false,
                'show_in_nav_menus' => false,
                'show_in_admin_bar' => false,
                'supports' => array( 'title' ),
                'hierarchical' => false,
                'rewrite' => false,
                'query_var' => false,
                'publicly_queryable' => false,
                'exclude_from_search' => true,
                'capability_type' => 'post',
            );

            register_post_type( $this->post_type, $args );
        }

        /**
         * Plugin activation hook.
         */
        public function activate() {
            $this->register_custom_post_type();
            flush_rewrite_rules();

            // Create the options page post if it doesn't exist.
            $existing_post = get_posts( array(
                'post_type' => $this->post_type,
                'post_status' => 'publish',
                'title' => 'Options',
                'posts_per_page' => 1,
            ));

            if ( empty( $existing_post ) ) {
                $post_id = wp_insert_post( array(
                    'post_title' => 'Options',
                    'post_type' => $this->post_type,
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));

                if ( ! is_wp_error( $post_id ) ) {
                    update_option( 'co_options_post_id', $post_id );
                    $this->options_post_id = $post_id;
                }
            } else {
                update_option( 'co_options_post_id', $existing_post[0]->ID );
                $this->options_post_id = $existing_post[0]->ID;
            }
        }

        /**
         * Add the settings page to the admin menu.
         */
        public function add_settings_page() {
            add_options_page(
                __( 'Client Options', 'client-options' ),
                __( 'Client Options', 'client-options' ),
                'manage_options',
                'client-options',
                array( $this, 'render_settings_page' )
            );
        }

        /**
         * Render the settings page.
         */
        public function render_settings_page() {
            if ( ! current_user_can( 'manage_options' ) || 0 === $this->options_post_id ) {
                wp_die( __( 'You do not have sufficient permissions to access this page.', 'client-options' ) );
            }

            $days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
            $times = $this->get_business_hours_options();

            ?>
            <div class="wrap">
                <h1><?php esc_html_e( 'Client Options', 'client-options' ); ?></h1>
                <p><?php printf( esc_html__( 'Options Page Post ID: %d', 'client-options' ), esc_html( $this->options_post_id ) ); ?></p>
                <p><?php printf( esc_html__( 'Custom Post Type Slug: %s', 'client-options' ), esc_html( $this->post_type ) ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="co_save_settings">
                    <?php wp_nonce_field( 'co_save_settings', 'co_nonce' ); ?>

                    <h2><?php esc_html_e( 'Business Hours', 'client-options' ); ?></h2>
                    <table class="form-table">
                        <?php foreach ( $days as $day ) : 
                            $open_key = $this->meta_prefix . $day . '_open';
                            $closed_key = $this->meta_prefix . $day . '_closed';
                            $saved_open = get_post_meta( $this->options_post_id, $open_key, true );
                            $saved_closed = get_post_meta( $this->options_post_id, $closed_key, true );
                        ?>
                        <tr>
                            <th scope="row"><label for="<?php echo esc_attr( $day ); ?>_open"><?php echo esc_html( ucfirst( $day ) ); ?></label></th>
                            <td>
                                <select name="<?php echo esc_attr( $open_key ); ?>" id="<?php echo esc_attr( $day ); ?>_open">
                                    <?php foreach ( $times as $value => $label ) : ?>
                                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $saved_open, $value ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php esc_html_e( ' to ', 'client-options' ); ?>
                                <select name="<?php echo esc_attr( $closed_key ); ?>" id="<?php echo esc_attr( $day ); ?>_closed">
                                    <?php foreach ( $times as $value => $label ) : ?>
                                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $saved_closed, $value ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="description"><?php printf( esc_html__( 'Keys: %s and %s', 'client-options' ), esc_html( $open_key ), esc_html( $closed_key ) ); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </table>

                    <h2><?php esc_html_e( 'Business Info', 'client-options' ); ?></h2>
                    <table class="form-table">
                        <?php
                        $info_fields = array(
                            'address' => __( 'Address', 'client-options' ),
                            'phone' => __( 'Phone Number', 'client-options' ),
                            'email' => __( 'Email', 'client-options' ),
                        );

                        foreach ( $info_fields as $field => $label ) :
                            $key = $this->meta_prefix . $field;
                            $saved = get_post_meta( $this->options_post_id, $key, true );
                        ?>
                        <tr>
                            <th scope="row"><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
                            <td>
                                <input type="text" name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $saved ); ?>" class="regular-text">
                                <span class="description"><?php printf( esc_html__( 'Key: %s', 'client-options' ), esc_html( $key ) ); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </table>

                    <?php submit_button( __( 'Save Changes', 'client-options' ) ); ?>
                </form>
            </div>
            <?php
        }

        /**
         * Save the settings.
         */
        public function save_settings() {
            check_admin_referer( 'co_save_settings', 'co_nonce' );

            if ( ! current_user_can( 'manage_options' ) || 0 === $this->options_post_id ) {
                wp_die( __( 'You do not have sufficient permissions to access this page.', 'client-options' ) );
            }

            $days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
            $times = array_keys( $this->get_business_hours_options() ); // For validation.

            // Save business hours.
            foreach ( $days as $day ) {
                $open_key = $this->meta_prefix . $day . '_open';
                $closed_key = $this->meta_prefix . $day . '_closed';

                if ( isset( $_POST[ $open_key ] ) && in_array( $_POST[ $open_key ], $times, true ) ) {
                    update_post_meta( $this->options_post_id, $open_key, sanitize_text_field( $_POST[ $open_key ] ) );
                } else {
                    delete_post_meta( $this->options_post_id, $open_key );
                }

                if ( isset( $_POST[ $closed_key ] ) && in_array( $_POST[ $closed_key ], $times, true ) ) {
                    update_post_meta( $this->options_post_id, $closed_key, sanitize_text_field( $_POST[ $closed_key ] ) );
                } else {
                    delete_post_meta( $this->options_post_id, $closed_key );
                }
            }

            // Save business info.
            $info_fields = array( 'address' => 'sanitize_text_field', 'phone' => 'sanitize_text_field', 'email' => 'sanitize_email' );

            foreach ( $info_fields as $field => $sanitize_func ) {
                $key = $this->meta_prefix . $field;

                if ( isset( $_POST[ $key ] ) ) {
                    $value = call_user_func( $sanitize_func, $_POST[ $key ] );
                    if ( ! empty( $value ) ) {
                        update_post_meta( $this->options_post_id, $key, $value );
                    } else {
                        delete_post_meta( $this->options_post_id, $key );
                    }
                }
            }

            wp_safe_redirect( admin_url( 'options-general.php?page=client-options' ) );
            exit;
        }

        /**
         * Get the business hours options.
         *
         * @return array
         */
        private function get_business_hours_options() {
            $times = array();
            for ( $h = 0; $h < 24; $h++ ) {
                for ( $m = 0; $m < 60; $m += 30 ) {
                    $time_24 = sprintf( '%02d:%02d', $h, $m );
                    $time_ampm = date( 'g:ia', strtotime( $time_24 ) );
                    $times[ $time_24 ] = $time_ampm;
                }
            }
            return $times;
        }
    }

    // Initialize the plugin.
    Plugin::get_instance();
}