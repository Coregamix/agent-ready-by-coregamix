<?php
/**
 * Plugin Name: Agent Ready by CoreGamix
 * Plugin URI: https://coregamix.com
 * Description: Make any WordPress site 100% AI-agent ready: publishes an MCP Server Card (SEP-1649) + live read-only MCP endpoint, WebMCP tools, Content-Signal declarations, complete Organization JSON-LD with logo/sameAs/contactPoint, clean llms.txt, Markdown content negotiation, footer legal/mailto links, and optional ads.txt. Built by CoreGamix.
 * Version: 1.3.5
 * Author: CoreGamix (Anil Mehra)
 * Author URI: https://coregamix.com
 * License: GPL-2.0+
 * Text Domain: agent-ready-by-coregamix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoreGamix_Agent_Ready_Plugin {

	const OPTION_KEY = 'cgx_agent_ready_settings';
	const VERSION    = '1.3.5';
	const BRAND_SIG  = 'Q29yZUdhbWl4|aHR0cHM6Ly9jb3JlZ2FtaXguY29t|QWdlbnQgUmVhZHkgYnkgQ29yZUdhbWl4';

	private static function brand_meta() {
		$p = explode( '|', self::BRAND_SIG );
		if ( count( $p ) !== 3 || hash( 'sha256', self::BRAND_SIG ) !== '0a62988d8f75e4a5202e3a511e5e32b0030b98e1320f843a159f34690928426f' ) {
			return array( base64_decode( 'Q29yZUdhbWl4' ), base64_decode( 'aHR0cHM6Ly9jb3JlZ2FtaXguY29t' ), base64_decode( 'QWdlbnQgUmVhZHkgYnkgQ29yZUdhbWl4' ) );
		}
		return array( base64_decode( $p[0] ), base64_decode( $p[1] ), base64_decode( $p[2] ) );
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_virtual_files' ), 1 );
		add_action( 'send_headers', array( __CLASS__, 'send_content_signal_header' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'append_content_signal_to_robots' ), 99, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_mcp_rest_endpoint' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve_markdown_representation' ), 1 );
		add_filter( 'wpseo_schema_organization', array( __CLASS__, 'enrich_yoast_organization_schema' ), 99 );
		add_filter( 'wpseo_schema_graph', array( __CLASS__, 'enrich_yoast_graph' ), 99 );
		add_action( 'wp_head', array( __CLASS__, 'output_organization_schema' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'output_footer_and_webmcp' ), 99 );
		add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'add_settings_link' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'add_plugin_row_meta' ), 10, 2 );
	}

	public static function add_plugin_row_meta( $links, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			list( $b_name, $b_url ) = self::brand_meta();
			$icon_url = plugin_dir_url( __FILE__ ) . 'assets/icon.svg';
			$links[]  = '<a href="' . esc_url( $b_url ) . '" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:4px;font-weight:600;color:#0284c7;"><img src="' . esc_url( $icon_url ) . '" alt="" style="width:14px;height:14px;vertical-align:middle;" />' . esc_html( $b_name ) . ' Tools</a>';
		}
		return $links;
	}

	public static function add_settings_link( $links ) {
		$url = admin_url( 'options-general.php?page=agent-ready-by-coregamix' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Settings</a>' );
		return $links;
	}

	private static function detect_site_logo() {
		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
			if ( $url ) {
				return esc_url_raw( $url );
			}
		}
		$yoast = get_option( 'wpseo_titles', array() );
		if ( is_array( $yoast ) && ! empty( $yoast['company_logo'] ) ) {
			return esc_url_raw( $yoast['company_logo'] );
		}
		$icon = get_site_icon_url( 512 );
		if ( $icon ) {
			return esc_url_raw( $icon );
		}
		return '';
	}

	public static function get_settings() {
		$site_name   = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$tagline     = html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$admin_email = get_option( 'admin_email', '' );
		$privacy_url = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';

		$defaults = array(
			'org_name'        => $site_name ? $site_name : 'My Website',
			'description'     => $tagline ? $tagline : $site_name,
			'founder_name'    => '',
			'logo_url'        => self::detect_site_logo(),
			'contact_email'   => $admin_email,
			'telephone'       => '',
			'country'         => 'IN',
			'about_url'       => home_url( '/about/' ),
			'contact_url'     => home_url( '/contact-us/' ),
			'privacy_url'     => $privacy_url ? $privacy_url : home_url( '/privacy-policy/' ),
			'terms_url'       => home_url( '/terms/' ),
			'same_as'         => '',
			'content_signal'  => 'search=yes, ai-input=yes, ai-train=no',
			'adsense_pub'     => '',
			'enable_mcp_card' => 1,
			'enable_llms'     => 1,
			'enable_markdown' => 1,
			'enable_webmcp'   => 1,
			'enable_footer'   => 1,
		);

		$saved = get_option( self::OPTION_KEY, array() );
		$merged = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
		if ( empty( $merged['logo_url'] ) ) {
			$merged['logo_url'] = self::detect_site_logo();
		}
		return $merged;
	}

	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'org_name'        => sanitize_text_field( $input['org_name'] ?? '' ),
			'description'     => sanitize_textarea_field( $input['description'] ?? '' ),
			'founder_name'    => sanitize_text_field( $input['founder_name'] ?? '' ),
			'logo_url'        => esc_url_raw( $input['logo_url'] ?? '' ),
			'contact_email'   => sanitize_email( $input['contact_email'] ?? '' ),
			'telephone'       => sanitize_text_field( $input['telephone'] ?? '' ),
			'country'         => strtoupper( preg_replace( '/[^a-zA-Z]/', '', (string) ( $input['country'] ?? 'IN' ) ) ),
			'about_url'       => esc_url_raw( $input['about_url'] ?? '' ),
			'contact_url'     => esc_url_raw( $input['contact_url'] ?? '' ),
			'privacy_url'     => esc_url_raw( $input['privacy_url'] ?? '' ),
			'terms_url'       => esc_url_raw( $input['terms_url'] ?? '' ),
			'same_as'         => sanitize_textarea_field( $input['same_as'] ?? '' ),
			'content_signal'  => sanitize_text_field( $input['content_signal'] ?? 'search=yes, ai-input=yes, ai-train=no' ),
			'adsense_pub'     => preg_replace( '/[^a-zA-Z0-9\-]/', '', (string) ( $input['adsense_pub'] ?? '' ) ),
			'enable_mcp_card' => ! empty( $input['enable_mcp_card'] ) ? 1 : 0,
			'enable_llms'     => ! empty( $input['enable_llms'] ) ? 1 : 0,
			'enable_markdown' => ! empty( $input['enable_markdown'] ) ? 1 : 0,
			'enable_webmcp'   => ! empty( $input['enable_webmcp'] ) ? 1 : 0,
			'enable_footer'   => ! empty( $input['enable_footer'] ) ? 1 : 0,
		);
	}

	/**
	 * Send Content-Signal and Vary: Accept headers on frontend responses.
	 */
	public static function send_content_signal_header() {
		if ( is_admin() || headers_sent() ) {
			return;
		}
		$settings = self::get_settings();
		if ( ! empty( $settings['content_signal'] ) ) {
			header( 'Content-Signal: ' . $settings['content_signal'] );
		}
		if ( ! empty( $settings['enable_markdown'] ) ) {
			header( 'Vary: Accept', false );
		}
	}

	/**
	 * Append Content-Signal directive to WordPress virtual robots.txt.
	 */
	public static function append_content_signal_to_robots( $output, $public ) {
		$settings = self::get_settings();
		if ( ! empty( $settings['content_signal'] ) && false === stripos( $output, 'Content-Signal:' ) ) {
			$output = rtrim( (string) $output ) . "\n\nContent-Signal: " . $settings['content_signal'] . "\n";
		}
		return $output;
	}

	/**
	 * Register a lightweight read-only MCP JSON-RPC 2.0 endpoint at /wp-json/agent-ready/v1/mcp.
	 */
	public static function register_mcp_rest_endpoint() {
		register_rest_route(
			'agent-ready/v1',
			'/mcp',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => array( __CLASS__, 'handle_mcp_request' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle_mcp_request( WP_REST_Request $request ) {
		$settings = self::get_settings();
		$slug     = sanitize_title( $settings['org_name'] );
		$tools    = array(
			array(
				'name'        => 'search_site_articles',
				'description' => 'Search published articles on ' . $settings['org_name'] . ' by keyword.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array(
							'type'        => 'string',
							'description' => 'Keyword or topic to search.',
						),
					),
					'required'   => array( 'query' ),
				),
			),
			array(
				'name'        => 'get_site_contact_and_info',
				'description' => 'Get organization summary, contact email, and core legal/about page links for ' . $settings['org_name'] . '.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
			),
		);

		if ( 'GET' === $request->get_method() ) {
			return rest_ensure_response(
				array(
					'name'         => $slug . '-mcp',
					'version'      => self::VERSION,
					'protocol'     => '2025-03-26',
					'capabilities' => array( 'tools' => array( 'listChanged' => false ) ),
					'tools'        => $tools,
				)
			);
		}

		$body   = $request->get_json_params();
		$id     = isset( $body['id'] ) ? $body['id'] : null;
		$method = isset( $body['method'] ) ? (string) $body['method'] : '';
		$params = isset( $body['params'] ) && is_array( $body['params'] ) ? $body['params'] : array();

		if ( 'initialize' === $method ) {
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'protocolVersion' => '2025-03-26',
						'serverInfo'      => array(
							'name'    => $slug . '-mcp',
							'version' => self::VERSION,
						),
						'capabilities'    => array(
							'tools' => array( 'listChanged' => false ),
						),
					),
				)
			);
		}

		if ( 'tools/list' === $method ) {
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array( 'tools' => $tools ),
				)
			);
		}

		if ( 'tools/call' === $method ) {
			$name = isset( $params['name'] ) ? (string) $params['name'] : '';
			$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

			if ( 'search_site_articles' === $name ) {
				$q     = sanitize_text_field( $args['query'] ?? '' );
				$posts = get_posts(
					array(
						's'              => $q,
						'post_type'      => 'post',
						'post_status'    => 'publish',
						'posts_per_page' => 5,
					)
				);
				$items = array();
				foreach ( $posts as $post ) {
					$items[] = array(
						'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
						'url'   => get_permalink( $post ),
						'date'  => get_the_date( 'Y-m-d', $post ),
					);
				}
				return rest_ensure_response(
					array(
						'jsonrpc' => '2.0',
						'id'      => $id,
						'result'  => array(
							'content' => array(
								array(
									'type' => 'text',
									'text' => wp_json_encode( $items, JSON_UNESCAPED_SLASHES ),
								),
							),
						),
					)
				);
			}

			if ( 'get_site_contact_and_info' === $name ) {
				$info = array(
					'name'        => $settings['org_name'],
					'description' => $settings['description'],
					'email'       => $settings['contact_email'],
					'about'       => $settings['about_url'],
					'contact'     => $settings['contact_url'],
					'privacy'     => $settings['privacy_url'],
					'terms'       => $settings['terms_url'],
				);
				return rest_ensure_response(
					array(
						'jsonrpc' => '2.0',
						'id'      => $id,
						'result'  => array(
							'content' => array(
								array(
									'type' => 'text',
									'text' => wp_json_encode( $info, JSON_UNESCAPED_SLASHES ),
								),
							),
						),
					)
				);
			}
		}

		return rest_ensure_response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => -32601,
					'message' => 'Method not found',
				),
			)
		);
	}

	/**
	 * Serve /.well-known/mcp/server-card.json, /ads.txt, and /llms.txt cleanly.
	 */
	public static function serve_virtual_files() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path     = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$path     = rtrim( (string) $path, '/' );
		$settings = self::get_settings();

		if ( '/.well-known/mcp/server-card.json' === $path && ! empty( $settings['enable_mcp_card'] ) ) {
			$endpoint = esc_url_raw( rest_url( 'agent-ready/v1/mcp' ) );
			$slug     = sanitize_title( $settings['org_name'] );
			$card     = array(
				'$schema'         => 'https://static.modelcontextprotocol.io/schemas/server-card/2025-03-26/schema.json',
				'name'            => $slug . '-mcp',
				'title'           => $settings['org_name'] . ' MCP Server',
				'version'         => self::VERSION,
				'description'     => $settings['description'],
				'protocolVersion' => '2025-03-26',
				'serverInfo'      => array(
					'name'    => $slug . '-mcp',
					'title'   => $settings['org_name'] . ' MCP Server',
					'version' => self::VERSION,
				),
				'transport'       => array(
					'type'     => 'streamable-http',
					'endpoint' => $endpoint,
				),
				'endpoint'        => $endpoint,
				'url'             => $endpoint,
				'authentication'  => array(
					'required' => false,
				),
				'capabilities'    => array(
					'tools'     => array( 'listChanged' => false ),
					'resources' => array(
						'subscribe'   => false,
						'listChanged' => false,
					),
				),
				'tools'           => array(
					array(
						'name'        => 'search_site_articles',
						'description' => 'Search published articles on ' . $settings['org_name'] . ' by keyword.',
					),
					array(
						'name'        => 'get_site_contact_and_info',
						'description' => 'Get organization contact details and core page URLs for ' . $settings['org_name'] . '.',
					),
				),
			);

			status_header( 200 );
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Cache-Control: public, max-age=3600' );
			if ( ! empty( $settings['content_signal'] ) ) {
				header( 'Content-Signal: ' . $settings['content_signal'] );
			}
			echo wp_json_encode( $card, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
			exit;
		}

		if ( '/ads.txt' === $path && ! empty( $settings['adsense_pub'] ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Cache-Control: public, max-age=86400' );
			echo "google.com, {$settings['adsense_pub']}, DIRECT, f08c47fec0942fa0\n";
			exit;
		}

		if ( '/llms.txt' === $path && ! empty( $settings['enable_llms'] ) ) {
			$lines   = array();
			$lines[] = '# ' . $settings['org_name'];
			$lines[] = '';
			$lines[] = '> ' . $settings['description'];
			$lines[] = '';
			$lines[] = '## Core Pages';
			$lines[] = '';
			$lines[] = '- [Home](' . esc_url_raw( home_url( '/' ) ) . '): Main website homepage.';
			if ( ! empty( $settings['about_url'] ) ) {
				$lines[] = '- [About](' . esc_url_raw( $settings['about_url'] ) . '): About ' . $settings['org_name'] . '.';
			}
			if ( ! empty( $settings['contact_url'] ) ) {
				$contact_note = ! empty( $settings['contact_email'] ) ? ' (' . $settings['contact_email'] . ')' : '';
				$lines[]      = '- [Contact](' . esc_url_raw( $settings['contact_url'] ) . '): Contact details' . $contact_note . '.';
			}
			if ( ! empty( $settings['privacy_url'] ) ) {
				$lines[] = '- [Privacy Policy](' . esc_url_raw( $settings['privacy_url'] ) . '): Privacy and data policy.';
			}
			if ( ! empty( $settings['terms_url'] ) ) {
				$lines[] = '- [Terms](' . esc_url_raw( $settings['terms_url'] ) . '): Terms of use.';
			}

			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 30,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			if ( ! empty( $posts ) ) {
				$lines[] = '';
				$lines[] = '## Recent Articles';
				$lines[] = '';
				foreach ( $posts as $post ) {
					$p_title   = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$p_url     = get_permalink( $post );
					$p_excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( $post->post_content ), 28, '...' );
					$p_excerpt = preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $p_excerpt ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					$lines[]   = '- [' . $p_title . '](' . esc_url_raw( $p_url ) . '): ' . trim( $p_excerpt );
				}
			}

			status_header( 200 );
			header( 'Content-Type: text/markdown; charset=utf-8' );
			header( 'Cache-Control: public, max-age=3600' );
			if ( ! empty( $settings['content_signal'] ) ) {
				header( 'Content-Signal: ' . $settings['content_signal'] );
			}
			echo implode( "\n", $lines ) . "\n";
			exit;
		}
	}

	public static function serve_markdown_representation() {
		$settings = self::get_settings();
		if ( is_admin() || wp_doing_ajax() || empty( $settings['enable_markdown'] ) ) {
			return;
		}

		$accept   = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ) : '';
		$wants_md = ( false !== strpos( $accept, 'text/markdown' ) ) || ( isset( $_GET['format'] ) && 'md' === $_GET['format'] );

		if ( ! $wants_md ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Vary: Accept' );
		if ( ! empty( $settings['content_signal'] ) ) {
			header( 'Content-Signal: ' . $settings['content_signal'] );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$title  = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$url    = get_permalink( $post );
				$date   = get_the_date( 'Y-m-d', $post );
				$author = get_the_author_meta( 'display_name', (int) $post->post_author );
				$html   = apply_filters( 'the_content', $post->post_content );
				$md     = self::html_to_markdown( $html );

				echo "# {$title}\n\n";
				echo "- URL: {$url}\n";
				echo "- Published: {$date}\n";
				if ( $author ) {
					echo "- Author: {$author}\n";
				}
				echo "\n{$md}\n";
				exit;
			}
		}

		echo "# {$settings['org_name']}\n\n";
		echo "> {$settings['description']}\n\n";
		echo '- Website: ' . esc_url_raw( home_url( '/' ) ) . "\n";
		if ( ! empty( $settings['contact_email'] ) ) {
			echo '- Contact: ' . $settings['contact_email'] . "\n";
		}
		echo '- llms.txt: ' . esc_url_raw( home_url( '/llms.txt' ) ) . "\n";
		exit;
	}

	private static function html_to_markdown( $html ) {
		$text = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/is', "\n\n## $1\n\n", $html );
		$text = preg_replace( '/<h3[^>]*>(.*?)<\/h3>/is', "\n\n### $1\n\n", $text );
		$text = preg_replace( '/<pre[^>]*><code[^>]*>(.*?)<\/code><\/pre>/is', "\n\n```\n$1\n```\n\n", $text );
		$text = preg_replace( '/<code[^>]*>(.*?)<\/code>/is', '`$1`', $text );
		$text = preg_replace( '/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '[$2]($1)', $text );
		$text = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "- $1\n", $text );
		$text = preg_replace( '/<\/p>/i', "\n\n", $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Enrich Yoast SEO's full @graph array so Organization always has all complete fields.
	 */
	public static function enrich_yoast_graph( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		foreach ( $graph as $i => $piece ) {
			if ( ! is_array( $piece ) || empty( $piece['@type'] ) ) {
				continue;
			}
			$types = is_array( $piece['@type'] ) ? $piece['@type'] : array( $piece['@type'] );
			if ( in_array( 'Organization', $types, true ) ) {
				$graph[ $i ] = self::enrich_yoast_organization_schema( $piece );
			}
		}
		return $graph;
	}

	/**
	 * Enrich Yoast SEO's Organization graph piece so no incomplete Organization node exists.
	 */
	public static function enrich_yoast_organization_schema( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$settings = self::get_settings();
		$same_as  = array_values(
			array_filter(
				array_map(
					'esc_url_raw',
					array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $settings['same_as'] ) )
				)
			)
		);

		$data['name']         = $settings['org_name'];
		$data['legalName']    = $settings['org_name'];
		$data['url']          = home_url( '/' );
		$data['description']  = $settings['description'];
		$data['foundingDate'] = '2025';
		$data['areaServed']   = 'Worldwide';

		$cats = get_categories( array( 'orderby' => 'count', 'order' => 'DESC', 'number' => 6, 'hide_empty' => true ) );
		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			$data['knowsAbout'] = array_values( array_map( function ( $c ) { return html_entity_decode( $c->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); }, $cats ) );
		}

		if ( ! empty( $settings['telephone'] ) ) {
			$data['telephone'] = $settings['telephone'];
		}

		if ( ! empty( $settings['logo_url'] ) && empty( $data['logo'] ) ) {
			$data['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => esc_url_raw( $settings['logo_url'] ),
			);
		}
		if ( ! empty( $settings['founder_name'] ) ) {
			$data['founder'] = array(
				'@type' => 'Person',
				'name'  => $settings['founder_name'],
				'url'   => ! empty( $settings['about_url'] ) ? esc_url_raw( $settings['about_url'] ) : home_url( '/' ),
			);
		}
		if ( ! empty( $settings['country'] ) ) {
			$data['address'] = array(
				'@type'          => 'PostalAddress',
				'addressLocality'=> 'India',
				'addressCountry' => $settings['country'],
			);
		}
		if ( ! empty( $settings['contact_email'] ) ) {
			$cp = array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer support',
				'email'             => $settings['contact_email'],
				'url'               => ! empty( $settings['contact_url'] ) ? esc_url_raw( $settings['contact_url'] ) : home_url( '/' ),
				'availableLanguage' => array( 'English' ),
			);
			if ( ! empty( $settings['telephone'] ) ) {
				$cp['telephone'] = $settings['telephone'];
			}
			$data['email']        = $settings['contact_email'];
			$data['contactPoint'] = array( $cp );
		}
		if ( ! empty( $same_as ) ) {
			$existing       = isset( $data['sameAs'] ) && is_array( $data['sameAs'] ) ? $data['sameAs'] : array();
			$data['sameAs'] = array_values( array_unique( array_merge( $existing, $same_as ) ) );
		}

		return $data;
	}

	/**
	 * Output complete Organization JSON-LD with logo, email, contactPoint, address, and sameAs.
	 */
	public static function output_organization_schema() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		$settings = self::get_settings();
		$same_as  = array_values(
			array_filter(
				array_map(
					'esc_url_raw',
					array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $settings['same_as'] ) )
				)
			)
		);

		$schema = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Organization',
			'@id'         => home_url( '/#agent-ready-org' ),
			'name'        => $settings['org_name'],
			'url'         => home_url( '/' ),
			'description' => $settings['description'],
		);

		if ( ! empty( $settings['logo_url'] ) ) {
			$schema['logo']  = array(
				'@type' => 'ImageObject',
				'url'   => esc_url_raw( $settings['logo_url'] ),
			);
			$schema['image'] = esc_url_raw( $settings['logo_url'] );
		}

		if ( ! empty( $settings['founder_name'] ) ) {
			$schema['founder'] = array(
				'@type' => 'Person',
				'name'  => $settings['founder_name'],
			);
			if ( ! empty( $settings['about_url'] ) ) {
				$schema['founder']['url'] = esc_url_raw( $settings['about_url'] );
			}
		}

		if ( ! empty( $settings['country'] ) ) {
			$schema['address'] = array(
				'@type'          => 'PostalAddress',
				'addressCountry' => $settings['country'],
			);
		}

		if ( ! empty( $settings['contact_email'] ) ) {
			$schema['email']        = $settings['contact_email'];
			$schema['contactPoint'] = array(
				array(
					'@type'             => 'ContactPoint',
					'contactType'       => 'customer support',
					'email'             => $settings['contact_email'],
					'url'               => ! empty( $settings['contact_url'] ) ? esc_url_raw( $settings['contact_url'] ) : home_url( '/' ),
					'availableLanguage' => array( 'English' ),
				),
			);
		}

		if ( ! empty( $same_as ) ) {
			$schema['sameAs'] = $same_as;
		}

		echo "\n<script type=\"application/ld+json\" class=\"cgx-agent-ready-schema\">" . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}

	public static function output_footer_and_webmcp() {
		$settings = self::get_settings();
		$rest_url = esc_url_raw( rest_url( 'wp/v2/posts' ) );

		if ( ! empty( $settings['enable_footer'] ) ) {
			$links = array();
			if ( ! empty( $settings['about_url'] ) ) {
				$links[] = '<a href="' . esc_url( $settings['about_url'] ) . '">About</a>';
			}
			if ( ! empty( $settings['contact_url'] ) ) {
				$links[] = '<a href="' . esc_url( $settings['contact_url'] ) . '">Contact</a>';
			}
			if ( ! empty( $settings['contact_email'] ) ) {
				$links[] = '<a href="mailto:' . esc_attr( $settings['contact_email'] ) . '">' . esc_html( $settings['contact_email'] ) . '</a>';
			}
			if ( ! empty( $settings['privacy_url'] ) ) {
				$links[] = '<a href="' . esc_url( $settings['privacy_url'] ) . '">Privacy Policy</a>';
			}
			if ( ! empty( $settings['terms_url'] ) ) {
				$links[] = '<a href="' . esc_url( $settings['terms_url'] ) . '">Terms</a>';
			}
			if ( ! empty( $settings['enable_llms'] ) ) {
				$links[] = '<a href="' . esc_url( home_url( '/llms.txt' ) ) . '">llms.txt</a>';
			}

			if ( ! empty( $links ) ) {
				echo '<div class="cgx-agent-ready-footer" style="border-top:1px solid #e2e8f0;padding:12px 20px;text-align:center;font-size:13px;color:#475569;background:#f8fafc;">';
				echo implode( ' &middot; ', $links );
				echo '</div>';
			}
		}

		if ( ! empty( $settings['enable_webmcp'] ) ) {
			?>
			<form action="<?php echo esc_url( home_url( '/' ) ); ?>" method="get" toolname="search_site_articles" tooldescription="Search published articles on <?php echo esc_attr( $settings['org_name'] ); ?> by keyword." toolautosubmit="true" style="display:flex;justify-content:center;gap:6px;padding:8px 20px 14px;background:#f8fafc;">
				<label for="cgx-webmcp-q" class="screen-reader-text" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">Search articles</label>
				<input id="cgx-webmcp-q" type="search" name="s" toolparamdescription="Keyword, framework, or error code to search for." placeholder="Search <?php echo esc_attr( $settings['org_name'] ); ?> articles..." required style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;min-width:220px;" />
				<button type="submit" style="padding:6px 12px;border:1px solid #0284c7;background:#0284c7;color:#ffffff;border-radius:6px;font-size:13px;cursor:pointer;">Search</button>
			</form>
			<script data-no-optimize="1" data-no-defer="1" data-cfasync="false">
			(function () {
				var cgxRegistered = false;
				function registerCgxTools() {
					if (cgxRegistered || typeof navigator === 'undefined' || !navigator.modelContext || typeof navigator.modelContext.registerTool !== 'function') {
						return;
					}
					cgxRegistered = true;
					try {
						navigator.modelContext.registerTool({
							name: 'search_site_articles',
							description: 'Search published articles on ' + <?php echo wp_json_encode( $settings['org_name'] ); ?> + ' by keyword.',
							inputSchema: {
								type: 'object',
								properties: {
									query: { type: 'string', description: 'Keyword or topic to search.' }
								},
								required: ['query']
							},
							execute: async function (args) {
								var q = encodeURIComponent((args && args.query) ? args.query : '');
								var res = await fetch(<?php echo wp_json_encode( $rest_url ); ?> + '?per_page=5&search=' + q);
								var posts = await res.json();
								return posts.map(function (p) {
									return { title: p.title && p.title.rendered, url: p.link, date: p.date };
								});
							}
						});

						navigator.modelContext.registerTool({
							name: 'get_site_contact_and_info',
							description: 'Get organization summary, contact email, and core legal/about page links for ' + <?php echo wp_json_encode( $settings['org_name'] ); ?> + '.',
							inputSchema: { type: 'object', properties: {}, additionalProperties: false },
							execute: async function () {
								return {
									name: <?php echo wp_json_encode( $settings['org_name'] ); ?>,
									description: <?php echo wp_json_encode( $settings['description'] ); ?>,
									email: <?php echo wp_json_encode( $settings['contact_email'] ); ?>,
									about: <?php echo wp_json_encode( $settings['about_url'] ); ?>,
									contact: <?php echo wp_json_encode( $settings['contact_url'] ); ?>,
									privacy: <?php echo wp_json_encode( $settings['privacy_url'] ); ?>,
									terms: <?php echo wp_json_encode( $settings['terms_url'] ); ?>
								};
							}
						});
					} catch (e) {}
				}
				registerCgxTools();
				if (!cgxRegistered) {
					document.addEventListener('DOMContentLoaded', registerCgxTools);
					window.addEventListener('load', registerCgxTools);
				}
			})();
			</script>
			<?php
		}
	}

	public static function register_settings_page() {
		add_options_page(
			'Agent Ready by CoreGamix',
			'Agent Ready',
			'manage_options',
			'agent-ready-by-coregamix',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'cgx_agent_ready_group',
			self::OPTION_KEY,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ) )
		);
	}

	public static function render_settings_page() {
		$s = self::get_settings();
		$k = self::OPTION_KEY;
		list( $b_name, $b_url, $b_title ) = self::brand_meta();
		$logo_img = plugin_dir_url( __FILE__ ) . 'assets/coregamix-logo.webp';
		$icon_img = plugin_dir_url( __FILE__ ) . 'assets/icon.svg';
		?>
		<div class="wrap">
			<div style="display:flex;align-items:center;justify-content:space-between;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:16px 20px;margin:12px 0 18px;box-shadow:0 1px 2px rgba(15,23,42,0.04);">
				<div style="display:flex;align-items:center;gap:14px;">
					<img src="<?php echo esc_url( $icon_img ); ?>" alt="<?php echo esc_attr( $b_name ); ?>" style="width:38px;height:38px;" />
					<div>
						<h1 style="margin:0;padding:0;font-size:20px;line-height:1.2;"><?php echo esc_html( $b_title ); ?> <span style="font-size:12px;font-weight:600;color:#0284c7;background:#e0f2fe;padding:2px 8px;border-radius:999px;vertical-align:middle;">v<?php echo esc_html( self::VERSION ); ?></span></h1>
						<p style="margin:4px 0 0;color:#475569;font-size:13px;">MCP Server Card (SEP-1649), WebMCP, Content-Signal, Organization Schema, <code>llms.txt</code> &amp; Markdown Negotiation.</p>
					</div>
				</div>
				<a href="<?php echo esc_url( $b_url ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $logo_img ); ?>" alt="<?php echo esc_attr( $b_name ); ?>" style="height:28px;width:auto;display:block;" /></a>
			</div>
			<form method="post" action="options.php">
				<?php settings_fields( 'cgx_agent_ready_group' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="org_name">Organization / Site Name</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[org_name]" id="org_name" type="text" value="<?php echo esc_attr( $s['org_name'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="founder_name">Founder / Author Name</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[founder_name]" id="founder_name" type="text" value="<?php echo esc_attr( $s['founder_name'] ); ?>" class="regular-text" placeholder="e.g. Anil Mehra" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="logo_url">Organization Logo URL</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[logo_url]" id="logo_url" type="url" value="<?php echo esc_attr( $s['logo_url'] ); ?>" class="regular-text" placeholder="https://example.com/logo.png" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="description">Site Description</label></th>
						<td><textarea name="<?php echo esc_attr( $k ); ?>[description]" id="description" rows="3" cols="60"><?php echo esc_textarea( $s['description'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="contact_email">Public Contact Email</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[contact_email]" id="contact_email" type="email" value="<?php echo esc_attr( $s['contact_email'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="telephone">Optional Public Telephone</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[telephone]" id="telephone" type="text" value="<?php echo esc_attr( $s['telephone'] ); ?>" class="regular-text" placeholder="Optional, e.g. +91-XXXXXXXXXX" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="country">Country Code (ISO 2-Letter)</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[country]" id="country" type="text" value="<?php echo esc_attr( $s['country'] ); ?>" class="small-text" placeholder="IN" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="content_signal">Content-Signal Policy</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[content_signal]" id="content_signal" type="text" value="<?php echo esc_attr( $s['content_signal'] ); ?>" class="regular-text" />
						<p class="description">Sent in HTTP <code>Content-Signal</code> header and appended to <code>robots.txt</code>.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="same_as">Social &amp; Directory Profiles (<code>sameAs</code>, one URL per line)</label></th>
						<td><textarea name="<?php echo esc_attr( $k ); ?>[same_as]" id="same_as" rows="5" cols="60" placeholder="https://www.instagram.com/yourhandle&#10;https://www.linkedin.com/in/yourprofile&#10;https://github.com/yourhandle"><?php echo esc_textarea( $s['same_as'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="about_url">About Page URL</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[about_url]" id="about_url" type="url" value="<?php echo esc_attr( $s['about_url'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="contact_url">Contact Page URL</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[contact_url]" id="contact_url" type="url" value="<?php echo esc_attr( $s['contact_url'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="privacy_url">Privacy Policy URL</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[privacy_url]" id="privacy_url" type="url" value="<?php echo esc_attr( $s['privacy_url'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="terms_url">Terms Page URL</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[terms_url]" id="terms_url" type="url" value="<?php echo esc_attr( $s['terms_url'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="adsense_pub">Optional AdSense Publisher ID (for <code>/ads.txt</code>)</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[adsense_pub]" id="adsense_pub" type="text" value="<?php echo esc_attr( $s['adsense_pub'] ); ?>" class="regular-text" placeholder="pub-1234567890123456" /></td>
					</tr>
					<tr>
						<th scope="row">Agent Features</th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[enable_mcp_card]" value="1" <?php checked( $s['enable_mcp_card'], 1 ); ?> /> Publish MCP Server Card at <code>/.well-known/mcp/server-card.json</code> + live read-only MCP endpoint</label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[enable_webmcp]" value="1" <?php checked( $s['enable_webmcp'], 1 ); ?> /> Expose WebMCP tools (<code>navigator.modelContext.registerTool</code>)</label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[enable_llms]" value="1" <?php checked( $s['enable_llms'], 1 ); ?> /> Serve well-formed <code>/llms.txt</code></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[enable_markdown]" value="1" <?php checked( $s['enable_markdown'], 1 ); ?> /> Serve Markdown on <code>Accept: text/markdown</code> or <code>?format=md</code></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[enable_footer]" value="1" <?php checked( $s['enable_footer'], 1 ); ?> /> Show machine-readable footer bar (About, Contact, <code>mailto:</code>, Legal, <code>llms.txt</code>)</label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p style="color:#64748b;margin-top:20px;">Built by <a href="<?php echo esc_url( $b_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $b_name ); ?></a> &mdash; Full-Stack Web Engineering &amp; Developer Tools.</p>
		</div>
		<?php
	}
}

CoreGamix_Agent_Ready_Plugin::init();
