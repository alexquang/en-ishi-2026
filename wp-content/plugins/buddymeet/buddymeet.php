<?php
/**
Plugin Name: BuddyMeet
Plugin URI:
Description: Adds a meeting room with video and audio capabilities to BuddyPress. Powered by <a target="_blank" href="https://jitsi.org/"> Jitsi Meet </a>.
Version: 2.6.0
Requires at least: 4.6.0
Tags: buddypress
License: GPL V2
Author: Cytech <wp@cytech.gr>
Author URI: https://www.cytechmobile.com
Text Domain: buddymeet
Domain Path: /languages
*/

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BuddyMeet' ) ) :
/**
 * Main BuddyMeet Class
 */
class BuddyMeet {
    public $version;
    public $file;
    public $basename;
    public $plugin_dir;
    public $plugin_url;
    public $includes_dir;
    public $lang_dir;
    public $buddymeet_slug;
    public $includes_url;
    public $buddymeet_name;
    public $domain;
    public $errors;


    const USER_ROOMS_PREFIX = 'buddymeet_user_room_';
    const ROOM_MEMBERS_PREFIX = 'buddymeet_room_members_';
    const PUBLIC_JITSI_DOMAIN_OLD = 'meet.jit.si';
    const PUBLIC_JITSI_DOMAIN = '8x8.vc';

	private static $instance;

	/**
	 * Required BuddyPress version for the plugin.
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 *
	 * @var  string
	 */
	public static $required_bp_version = '2.6.0';

	/**
	 * BuddyPress config.
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public static $bp_config = array();

	/**
	 * Main BuddyMeet Instance
	 *
	 * Avoids the use of a global
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 *
	 * @uses BuddyMeet::setup_globals() to set the global needed
	 * @uses BuddyMeet::includes() to include the required files
	 * @uses BuddyMeet::setup_actions() to set up the hooks
	 * @return object the instance
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new BuddyMeet;
			self::$instance->setup_globals();
			self::$instance->includes();
			self::$instance->setup_actions();
		}
		return self::$instance;
	}


	private function __construct() { /* Do nothing here */ }

	/**
	 * Some usefull vars
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 *
	 * @uses plugin_basename()
	 * @uses plugin_dir_path() to build BuddyMeet plugin path
	 * @uses plugin_dir_url() to build BuddyMeet plugin url
	 */
	private function setup_globals() {
		$this->version    = '2.6.0';

		// Setup some base path and URL information
		$this->file       = __FILE__;
		$this->basename   = apply_filters( 'buddymeet_plugin_basename', plugin_basename( $this->file ) );
		$this->plugin_dir = apply_filters( 'buddymeet_plugin_dir_path', plugin_dir_path( $this->file ) );
		$this->plugin_url = apply_filters( 'buddymeet_plugin_dir_url',  plugin_dir_url ( $this->file ) );

		// Includes
		$this->includes_dir = apply_filters( 'buddymeet_includes_dir', trailingslashit( $this->plugin_dir . 'includes'  ) );
		$this->includes_url = apply_filters( 'buddymeet_includes_url', trailingslashit( $this->plugin_url . 'includes'  ) );

		// Languages
		$this->lang_dir  = apply_filters( 'buddymeet_lang_dir', trailingslashit( $this->plugin_dir . 'languages' ) );

		// BuddyMeet slug and name
		$this->buddymeet_slug = apply_filters( 'buddymeet_slug', 'meet-group' );
		$this->buddymeet_name = apply_filters( 'buddymeet_name', 'BuddyMeet' );

		$this->domain           = 'buddymeet';
		$this->errors           = new WP_Error(); // Feedback
	}

	/**
	 * Ιncludes the needed files
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 *
	 * @uses is_admin() for the settings files
	 */
	private function includes() {
		require( $this->includes_dir . 'buddymeet-actions.php'         );
		require( $this->includes_dir . 'buddymeet-functions.php'       );
		require( $this->includes_dir . 'buddymeet-jwt-class.php'       );

		//TODO CHECK ADMIN INTERFACES
		/*if( is_admin() ){
			require( $this->includes_dir . 'admin/buddymeet-admin.php' );
		}*/
	}


	/**
	 * The main hook used is bp_include to load our custom BuddyPress component
     *
     * @package BuddyMeet
	 * @since 1.0.0
	 */
	private function setup_actions() {
		// Add actions to plugin activation and deactivation hooks
		add_action( 'activate_'   . $this->basename, 'buddymeet_activation'   );
		add_action( 'deactivate_' . $this->basename, 'buddymeet_deactivation' );

        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		add_action( 'bp_loaded',  array( $this, 'load_textdomain' ) );
		add_action( 'bp_include', array( $this, 'load_component'  ) );

        add_action( 'bp_setup_nav', array($this, 'set_default_groups_nav'), 20 );

        add_action( 'admin_menu', array($this, 'admin_menu'), 10 );
        add_action( 'admin_init', array($this, 'register_settings'), 10 );

        add_filter( 'buddymeet_custom_settings', array($this, 'buddymeet_post_settings'), 9 );

        add_shortcode( 'buddymeet', array($this, 'add_shortcode'));

		do_action_ref_array( 'buddymeet_after_setup_actions', array( &$this ) );

        add_filter( 'buddymeet_groups_get_groupmeta', array($this, 'buddymeet_migrate_groupmeta'), 10, 3 );
	}

    public function admin_menu(){
        $page_title = __( buddymeet_get_name(), 'buddymeet' );
        $menu_title =  __( buddymeet_get_name(), 'buddymeet' );
        $capability = 'manage_options';
        $menu_slug  = buddymeet_get_slug();
        $function   = array($this, 'display_admin_menu_page');
        $icon_url   = 'dashicons-video-alt3';
        $position   = 20;

        add_menu_page( $page_title,$menu_title,$capability,$menu_slug,$function,$icon_url,$position );
    }

    public function display_admin_menu_page(){ ?>
        <h1><?php echo get_admin_page_title();?></h1>
        <form method="post" action="options.php">
            <?php settings_fields( 'buddymeet-settings' ); ?>
            <?php do_settings_sections( 'buddymeet-settings' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php echo __( 'Default Jitsi Domain', 'buddymeet' ); ?></th>
                    <td><input type="text" style="width: 80%" name="buddymeet_jitsi_domain" value="<?php echo BuddyMeet::get_default_jitsi_domain(); ?>"/></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo __( 'Application ID', 'buddymeet' ); ?></th>
                    <td><input style="width: 80%" type="text" name="buddymeet_jitsi_appid" value="<?php echo get_option('buddymeet_jitsi_appid', ""); ?>"/></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo __( 'Key ID', 'buddymeet' ); ?></th>
                    <td>
                        <input style="width: 80%" type="text" name="buddymeet_jitsi_apikeyid" value="<?php echo get_option('buddymeet_jitsi_apikeyid', ""); ?>"/>
                        <p class="description"> <?php esc_html_e( 'For the 8x8.vc domain, enter your API Key ID here. For self‑hosted servers, you may enter any value.', 'buddymeet' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo __( 'Private Key', 'buddymeet' ); ?></th>
                    <td>
                        <textarea style="width: 80%;" rows="10" name="buddymeet_jitsi_privatekey" placeholder="<?php echo get_option( 'buddymeet_jitsi_privatekey', '' ) ? esc_attr__( '************************************** (For security reasons the private key is not displayed)', 'buddymeet' ) : '';?>"></textarea>
                        <p class="description"> <?php esc_html_e( 'Paste your PEM‑encoded private key here to update it. Leave blank to keep the current key.', 'buddymeet' ); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    <?php }

    public function register_settings() {
        register_setting( 'buddymeet-settings', 'buddymeet_jitsi_domain' );
        register_setting( 'buddymeet-settings', 'buddymeet_jitsi_appid' );
        register_setting( 'buddymeet-settings', 'buddymeet_jitsi_apikeyid' );
        register_setting( 'buddymeet-settings', 'buddymeet_jitsi_privatekey' );
        register_setting( 'buddymeet-settings',  'buddymeet_jitsi_privatekey',
            ['sanitize_callback' => array($this, 'buddymeet_sanitize_privatekey') ]);
    }

    public function buddymeet_sanitize_privatekey( $new_value ) {
        if ( trim( $new_value ) === '' ) {
            return get_option( 'buddymeet_jitsi_privatekey', '' );
        }

        return $new_value;
    }

    public function set_default_groups_nav() {
        bp_core_new_nav_default (
            array(
                'parent_slug'       => buddymeet(),
                'subnav_slug'       => 'members',
                'screen_function'   => 'buddymeet_screen_members'
            )
        );
    }

	/**
	 * Loads the translation
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 * @uses get_locale()
	 * @uses load_textdomain()
	 */
	public function load_textdomain() {
		$locale = apply_filters( 'buddymeet_load_textdomain_get_locale', get_locale(), $this->domain );
		$mofile = sprintf( '%1$s-%2$s.mo', $this->domain, $locale );
		$mofile_global = WP_LANG_DIR . '/buddymeet/' . $mofile;

		if ( ! load_textdomain( $this->domain, $mofile_global ) ) {
			load_plugin_textdomain( $this->domain, false, basename( $this->plugin_dir ) . '/languages' );
		}
	}

    public function enqueue_styles(){
        if(function_exists( 'buddypress' )) {
            global $bp;
            if (buddymeet_get_slug() === $bp->current_action) {
                $sub_action = buddymeet_get_current_action();
                if ('members' === $sub_action) {
                    //Enqueue the jquery autocomplete library
                    wp_enqueue_style('buddymeet-invites-css', buddymeet_get_plugin_url() . "assets/css/invites.css", '', buddymeet_get_version(), 'screen');
                }
            }
        }

        wp_enqueue_style('buddymeet-css', buddymeet_get_plugin_url() . "assets/css/buddymeet.css", '', buddymeet_get_version(), 'screen');
    }

    public function enqueue_scripts(){
        $load_scripts = false;
        if (function_exists('bp_is_group') && bp_is_group()) {
            global $bp;
            if (isset($bp->current_action) && buddymeet_get_slug() === $bp->current_action) {
                $load_scripts = true;
            }
        }
        if(!$load_scripts && (is_page() || is_single() || is_singular())){
            $post = get_post();
            if($post && has_shortcode($post->post_content, buddymeet_get_slug())){
                $load_scripts = true;
            } else if( function_exists( 'buddypress' )){
                global $bp;
                if(buddymeet_get_slug() === $bp->current_action){
                    $load_scripts = true;
                }
            }
        }

        $load_scripts = apply_filters( 'buddymeet_enqueue_scripts_load_scripts', $load_scripts );

        if($load_scripts){
            $invites_js_file = $this->plugin_dir . 'assets/js/invites.js';
            $invites_js_ver  = file_exists($invites_js_file) ? filemtime($invites_js_file) : buddymeet_get_version();
            wp_enqueue_script('jquery-ui-autocomplete');
            wp_enqueue_script( 'buddymeet-invites-js', buddymeet_get_plugin_url()  . 'assets/js/invites.js', array( 'jquery', 'jquery-ui-autocomplete' ), $invites_js_ver, true );
            wp_localize_script('buddymeet-invites-js', 'args', array(
                'ajaxurl' =>  admin_url( 'admin-ajax.php', 'relative' ),
                'groupId' => bp_get_current_group_id()
            ));

            $css_file = get_stylesheet_directory() . '/assets-enishi/css/pt-zoom-meet.css';
            if (file_exists($css_file)) {
                wp_enqueue_style('pt-zoom-meet-css', get_stylesheet_directory_uri() . '/assets-enishi/css/pt-zoom-meet.css', array(), filemtime($css_file));
            }
            wp_enqueue_script('pt-peerjs', 'https://unpkg.com/peerjs@1.5.4/dist/peerjs.min.js', array(), '1.5.4', true);
            $js_file = get_stylesheet_directory() . '/assets-enishi/js/pt-zoom-meet.js';
            if (file_exists($js_file)) {
                wp_enqueue_script('pt-zoom-meet-js', get_stylesheet_directory_uri() . '/assets-enishi/js/pt-zoom-meet.js', array('pt-peerjs'), filemtime($js_file), true);
            }
        }
    }

	/**
	 * Finally, Load the component
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 */
	public function load_component() {
		if ( self::bail() ) {
			add_action( self::$bp_config['network_admin'] ? 'network_admin_notices' : 'admin_notices', array( $this, 'warning' ) );
		} else {
			require( $this->includes_dir . 'buddymeet-component-class.php' );
		}
	}

	/**
	 * Checks BuddyPress version
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 */
	public static function version_check() {
		// taking no risk
		if ( ! defined( 'BP_VERSION' ) )
			return false;

		return version_compare( BP_VERSION, self::$required_bp_version, '>=' );
	}

	/**
	 * Checks if your plugin's config is similar to BuddyPress
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 */
	public static function config_check() {
		/**
		 * blog_status    : true if your plugin is activated on the same blog
		 * network_active : true when your plugin is activated on the network
		 * network_status : BuddyPress & your plugin share the same network status
		 */
		self::$bp_config = array(
			'blog_status'    => false,
			'network_active' => false,
			'network_status' => true,
			'network_admin'  => false
		);

		$buddypress = false;

		if ( function_exists( 'buddypress' ) ) {
			$buddypress = buddypress()->basename;
		}

		if ( $buddypress && get_current_blog_id() == bp_get_root_blog_id() ) {
			self::$bp_config['blog_status'] = true;
		}

		$network_plugins = get_site_option( 'active_sitewide_plugins', array() );

		// No Network plugins
		if ( empty( $network_plugins ) )
			return self::$bp_config;

		$buddymeet = plugin_basename( __FILE__ );

		// Looking for BuddyMeet
		$check = array( $buddymeet );

		// And for BuddyPress if set
		if ( ! empty( $buddypress ) )
			$check = wp_parse_args($check, $buddypress);

		// Are they active on the network ?
		$network_active = array_diff( $check, array_keys( $network_plugins ) );

		// If result is 1, your plugin is network activated
		// and not BuddyPress or vice & versa. Config is not ok
		if ( count( $network_active ) == 1 )
			self::$bp_config['network_status'] = false;

		self::$bp_config['network_active'] = isset( $network_plugins[ $buddymeet ] );

		// We need to know if the BuddyPress is network activated to choose the right
		// notice ( admin or network_admin ) to display the warning message.
		self::$bp_config['network_admin']  = ! empty( $buddypress ) && isset( $network_plugins[ $buddypress ] );

		return self::$bp_config;
	}

	/**
	 * Bail if BuddyPress config is different than this plugin
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 */
	public static function bail() {
		$retval = false;

		$config = self::config_check();

		if ( ! self::version_check() || ! $config['blog_status'] || ! $config['network_status'] )
			$retval = true;

		return $retval;
	}

	/**
	 * Display a warning message to admin
	 *
	 * @package BuddyMeet
	 * @since 1.0.0
	 */
	public function warning() {
		$warnings = $resolve = array();

		if ( ! self::version_check() ) {
			$warnings[] = sprintf( esc_html__( 'BuddyMeet requires at least version %s of BuddyPress.', 'buddymeet' ), self::$required_bp_version );
			$resolve[]  = sprintf( esc_html__( 'Upgrade BuddyPress to at least version %s', 'buddymeet' ), self::$required_bp_version );
		}

		if ( ! empty( self::$bp_config ) ) {
			$config = self::$bp_config;
		} else {
			$config = self::config_check();
		}

		if ( ! $config['blog_status'] ) {
			$warnings[] = esc_html__( 'BuddyMeet requires to be activated on the blog where BuddyPress is activated.', 'buddymeet' );
			$resolve[]  = esc_html__( 'Activate BuddyMeet on the same blog than BuddyPress', 'buddymeet' );
		}

		if ( ! $config['network_status'] ) {
			$warnings[] = esc_html__( 'BuddyMeet and BuddyPress need to share the same network configuration.', 'buddymeet' );
			$resolve[]  = esc_html__( 'Make sure BuddyMeet is activated at the same level than BuddyPress on the network', 'buddymeet' );
		}

		if ( ! empty( $warnings ) ) {
			// Give some more explanations to administrator
			if ( is_super_admin() ) {
				$deactivate_link = ! empty( $config['network_active'] ) ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
				$deactivate_link = '<a href="' . esc_url( $deactivate_link ) . '">' . esc_html__( 'deactivate', 'buddymeet' ) . '</a>';
				$resolve_message = '<ol><li>' . sprintf( __( 'You should %s BuddyMeet', 'buddymeet' ), $deactivate_link ) . '</li>';

				foreach ( (array) $resolve as $step ) {
					$resolve_message .= '<li>' . $step . '</li>';
				}

				if ( $config['network_status'] && $config['blog_status']  )
					$resolve_message .= '<li>' . esc_html__( 'Once done try to activate BuddyMeet again.', 'buddymeet' ) . '</li></ol>';

				$warnings[] = $resolve_message;
			}

		?>
		<div id="message" class="error">
			<?php foreach ( $warnings as $warning ) : ?>
				<p><?php esc_html_e($warning); ?></p>
			<?php endforeach ; ?>
		</div>
		<?php
		}
	}

    /**
     * Registers the buddymeet shortcode
     * @param $params
     */
    public function add_shortcode($params) {
        global $wp;
        $params = apply_filters('buddymeet_custom_settings', $params);
        $params = wp_parse_args($params, buddymeet_default_settings());
        $hangoutMessage = __("The video call has been ended.", "buddymeet");

        // sanitize short code input parameters for echoing in JS
        $params = array_map(function($item) {
            return esc_js($item);
        }, $params);

        $app_id = trim((string) get_option('buddymeet_jitsi_appid', ""));
        $key_id = trim((string) get_option('buddymeet_jitsi_apikeyid', ""));
        $private_key = trim((string) get_option('buddymeet_jitsi_privatekey', ""));
        $has_jaas_creds = ($app_id !== '' && $key_id !== '' && $private_key !== '');

        $domain = !empty($params['domain']) ? trim((string) $params['domain']) : self::get_default_jitsi_domain();
        if (!$has_jaas_creds && ($domain === '8x8.vc' || $domain === self::PUBLIC_JITSI_DOMAIN_OLD || $domain === '')) {
            $domain = self::get_default_jitsi_domain();
        }
        $params['domain'] = $domain;

        $jwt = '';
        if ($has_jaas_creds) {
            $jwt_generator = new BuddyMeet_JWT($app_id, $key_id, $private_key);
            $user_data = [
                'id'     => isset($params['user_id']) ? $params['user_id'] : '',
                'name'   => isset($params['user']) ? $params['user'] : '',
                'avatar' => isset($params['avatar']) ? $params['avatar'] : '',
                'email'  => isset($params['email']) ? $params['email'] : '',
            ];
            $generated = $jwt_generator->generate_token($user_data, $params['room']);
            if (!empty($generated) && is_string($generated)) {
                $jwt = $generated;
            }
        }

        $room_name = !empty($params['room']) ? $params['room'] : ('enishi-meet-' . substr(md5(home_url($_SERVER['REQUEST_URI'] ?? '')), 0, 10));
        $parent_node = !empty($params['parent_node']) ? $params['parent_node'] : '#meet';
        $subject = !empty($params['subject']) ? $params['subject'] : __('Group Meeting', 'buddymeet');
        $user_name = !empty($params['user']) ? $params['user'] : 'Guest';
        $user_avatar = !empty($params['avatar']) ? $params['avatar'] : '';

        $zoom_config = [
            'ajaxUrl'    => admin_url('admin-ajax.php'),
            'room'       => $room_name,
            'parentNode' => $parent_node,
            'subject'    => $subject,
            'userName'   => $user_name,
            'userAvatar' => $user_avatar,
        ];

        $init_script = '(function(){ var run = function(){ if (typeof window.ptInitZoomMeet === "function") { window.ptInitZoomMeet(' . wp_json_encode($zoom_config) . '); } }; if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", run); } else { run(); } })();';

        $css_file = get_stylesheet_directory() . '/assets-enishi/css/pt-zoom-meet.css';
        $css_url  = file_exists($css_file) ? get_stylesheet_directory_uri() . '/assets-enishi/css/pt-zoom-meet.css?ver=' . filemtime($css_file) : '';
        $js_file  = get_stylesheet_directory() . '/assets-enishi/js/pt-zoom-meet.js';
        $js_url   = file_exists($js_file) ? get_stylesheet_directory_uri() . '/assets-enishi/js/pt-zoom-meet.js?ver=' . filemtime($js_file) : '';
        $peer_url = 'https://unpkg.com/peerjs@1.5.4/dist/peerjs.min.js';

        if (wp_doing_ajax()) {
            $inline_out = '';
            if ($css_url) {
                $inline_out .= '<link rel="stylesheet" href="' . esc_url($css_url) . '" />';
            }
            $inline_out .= '<script src="' . esc_url($peer_url) . '"></script>';
            if ($js_url) {
                $inline_out .= '<script src="' . esc_url($js_url) . '"></script>';
            }
            $inline_out .= '<div id="meet" data-pt-zoom-config="' . esc_attr(wp_json_encode($zoom_config)) . '"></div>';
            $inline_out .= '<script>if (typeof window.ptInitZoomMeet === "function") { window.ptInitZoomMeet(' . wp_json_encode($zoom_config) . '); }</script>';
            return $inline_out;
        } else {
            if (file_exists($css_file)) {
                wp_enqueue_style('pt-zoom-meet-css', get_stylesheet_directory_uri() . '/assets-enishi/css/pt-zoom-meet.css', array(), filemtime($css_file));
            }
            wp_enqueue_script('pt-peerjs', $peer_url, array(), '1.5.4', true);
            if (file_exists($js_file)) {
                wp_enqueue_script('pt-zoom-meet-js', get_stylesheet_directory_uri() . '/assets-enishi/js/pt-zoom-meet.js', array('pt-peerjs'), filemtime($js_file), true);
                wp_add_inline_script('pt-zoom-meet-js', $init_script);
            }
        }

        return '<div id="meet" data-pt-zoom-config="' . esc_attr(wp_json_encode($zoom_config)) . '"></div>';
    }

    public function get_jitsi_init_template(){
        return '(function initBuddyMeetRoom() {
            const domain = "%1$s";
            const settings = "%2$s";
            const toolbar = "%3$s";
            const parentEl = document.querySelector("%7$s");
            if (!parentEl) return;
            if (typeof JitsiMeetExternalAPI === "undefined") {
                parentEl.innerHTML = "<div style=\'padding:36px;text-align:center;color:#e2e8f0;\'>Unable to load meeting room library from " + domain + ". Please refresh the page.</div>";
                return;
            }
            const jwtToken = "%22$s";
            const options = {
                roomName: "%4$s",
                width: "%5$s",
                height: %6$d,
                parentNode: parentEl,
                configOverwrite: {
                    startAudioOnly: %8$b === 1,
                    startWithAudioMuted: false,
                    startWithVideoMuted: false,
                    prejoinPageEnabled: false,
                    disableDeepLinking: true,
                    enableWelcomePage: false,
                    defaultLanguage: "%9$s",
                    deeplinking: {
                        disabled: true
                    }
                },
                interfaceConfigOverwrite: {
                    filmStripOnly: %10$b === 1,
                    DEFAULT_BACKGROUND: "%11$s",
                    DEFAULT_REMOTE_DISPLAY_NAME: "Member",
                    SHOW_JITSI_WATERMARK: %12$b === 1,
                    SHOW_WATERMARK_FOR_GUESTS: %12$b === 1,
                    SHOW_BRAND_WATERMARK: %13$b === 1,
                    BRAND_WATERMARK_LINK: "%14$s",
                    LANG_DETECTION: true,
                    CONNECTION_INDICATOR_DISABLED: false,
                    VIDEO_QUALITY_LABEL_DISABLED: %15$b === 1,
                    SETTINGS_SECTIONS: settings ? settings.split(",") : ["devices","language","profile","sounds"],
                    TOOLBAR_BUTTONS: toolbar ? toolbar.split(",") : ["microphone","camera","desktop","chat","raisehand","tileview","fullscreen","hangup"]
                }
            };
            if (jwtToken) {
                options.jwt = jwtToken;
            }
            const api = new JitsiMeetExternalAPI(domain, options);
            if ("%16$s") {
                api.executeCommand("displayName", "%16$s");
            }
            if ("%17$s") {
                api.executeCommand("subject", "%17$s");
            }
            if ("%18$s") {
                api.executeCommand("avatarUrl", "%18$s");
            }

            api.addEventListener("participantRoleChanged", (event) => {
                if ("%19$s" && event.role === "moderator"){
                    api.executeCommand("password", "%19$s");
                }
            });

            api.addEventListener("readyToClose", () => {
                api.dispose();
                parentEl.innerHTML = "<div style=\'padding:48px 20px;text-align:center;color:#f8fafc;\'><h3 style=\'margin:0 0 10px;color:#fff;\'>%20$s</h3><button type=\'button\' onclick=\'window.location.reload()\' style=\'margin-top:8px;padding:10px 20px;border-radius:8px;border:0;background:#2563eb;color:#fff;font-weight:600;cursor:pointer;\'>Rejoin Meeting</button></div>";
            });

            window.api = api;
        })();';
    }

    public function buddymeet_post_settings($settings){
        $extra = array();
        if(is_page() || is_single()) {
            $post = get_post();
            if ($post && has_shortcode($post->post_content, buddymeet_get_slug())) {
                $user = wp_get_current_user();
                if($user->exists()) {
                    if (!array_key_exists('user_id', $settings)) {
                        $extra['user_id'] = $user->ID;
                    }
                    if (!array_key_exists('user', $settings)) {
                        $extra['user'] = $user->display_name;
                    }
                    if (!array_key_exists('email', $settings)) {
                        $extra['email'] = $user->user_email;
                    }
                    if (!array_key_exists('avatar', $settings)) {
                        $extra['avatar'] = get_avatar_url($user->ID);
                    }
                }
            }
        }

        return wp_parse_args($extra, $settings);
    }

    public function buddymeet_migrate_groupmeta($value, $group_id, $key) {
        if ($key === 'buddymeet_domain') {
            $app_id      = trim((string) get_option('buddymeet_jitsi_appid', ''));
            $private_key = trim((string) get_option('buddymeet_jitsi_privatekey', ''));
            $has_jaas    = ($app_id !== '' && $private_key !== '');
            if (empty($value) || $value === BuddyMeet::PUBLIC_JITSI_DOMAIN_OLD || ($value === BuddyMeet::PUBLIC_JITSI_DOMAIN && !$has_jaas)) {
                return BuddyMeet::get_default_jitsi_domain();
            }
        }
        return $value;
    }

    public static function get_default_jitsi_domain() {
        $domain      = trim((string) get_option('buddymeet_jitsi_domain', ''));
        $app_id      = trim((string) get_option('buddymeet_jitsi_appid', ''));
        $private_key = trim((string) get_option('buddymeet_jitsi_privatekey', ''));
        $has_jaas    = ($app_id !== '' && $private_key !== '');

        if (empty($domain) || $domain === BuddyMeet::PUBLIC_JITSI_DOMAIN_OLD || ($domain === BuddyMeet::PUBLIC_JITSI_DOMAIN && !$has_jaas)) {
            return 'meet.ffmuc.net';
        }
        return $domain;
    }

    public static function get_active_group_jitsi_domain($group_id = 0) {
        if ($group_id && function_exists('buddymeet_groups_get_groupmeta')) {
            $group_domain = trim((string) buddymeet_groups_get_groupmeta($group_id, 'buddymeet_domain', true));
            if ($group_domain !== '') {
                return $group_domain;
            }
        }
        return self::get_default_jitsi_domain();
    }
}

function buddymeet() {
	return buddymeet::instance();
}

buddymeet();

/**
 * BuddyMeet unistall Hook registration
 */
register_uninstall_hook( __FILE__, 'buddymeet_uninstall' );

endif;

