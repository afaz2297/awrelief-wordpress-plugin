<?php
/**
 * Front-end assets and the site-wide UI: preloader, cursor, basket drawer,
 * search, welcome popup and cookie banner.
 */

defined( 'ABSPATH' ) || exit;

class AFZ_Frontend {

	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_action( 'wp_head', array( $this, 'head' ), 1 );
		add_action( 'wp_head', array( $this, 'head_code' ), 99 );
		add_action( 'wp_footer', array( $this, 'global_ui' ), 5 );
		add_action( 'wp_footer', array( $this, 'trustbox_loader' ), 50 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		// Hello Elementor's own reset and theme styles are replaced by the design system.
		add_filter( 'hello_elementor_enqueue_style', '__return_false' );
		add_filter( 'hello_elementor_enqueue_theme_style', '__return_false' );
		add_filter( 'hello_elementor_header_footer', '__return_false' );
	}

	public static function asset_ver( $rel ) {
		$file = AFZ_DIR . $rel;
		return AFZ_VERSION . '.' . ( file_exists( $file ) ? filemtime( $file ) : '0' );
	}

	public static function is_editor() {
		return isset( $_GET['elementor-preview'] ) || ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor && \Elementor\Plugin::$instance->editor->is_edit_mode() ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public function assets() {
		wp_enqueue_style( 'afz-fonts', 'https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,opsz,wght@0,6..96,400..700;1,6..96,400..700&family=DM+Mono:wght@300;400&family=EB+Garamond:ital,wght@0,400;0,500;1,400&family=Hanken+Grotesk:wght@300;400;500;600&display=swap', array(), null );
		wp_enqueue_style( 'afazalif', AFZ_URL . 'assets/css/afazalif.css', array(), self::asset_ver( 'assets/css/afazalif.css' ) );

		wp_register_script( 'afz-gsap', AFZ_URL . 'assets/vendor/gsap.min.js', array(), '3.12.5', true );
		wp_register_script( 'afz-scrolltrigger', AFZ_URL . 'assets/vendor/ScrollTrigger.min.js', array( 'afz-gsap' ), '3.12.5', true );
		wp_register_script( 'afz-lenis', AFZ_URL . 'assets/vendor/lenis.min.js', array(), '1.1.13', true );
		wp_register_script( 'afz-smoke', AFZ_URL . 'assets/js/smoke.js', array(), self::asset_ver( 'assets/js/smoke.js' ), true );
		$deps = array( 'afz-gsap', 'afz-scrolltrigger' );
		if ( afz_on( 'smooth' ) ) {
			$deps[] = 'afz-lenis';
		}
		if ( afz_on( 'smoke' ) ) {
			$deps[] = 'afz-smoke';
		}
		wp_enqueue_script( 'afazalif', AFZ_URL . 'assets/js/afazalif.js', $deps, self::asset_ver( 'assets/js/afazalif.js' ), true );
		wp_localize_script( 'afazalif', 'AFZ', $this->config() );
	}

	private function config() {
		$wc = function_exists( 'WC' );
		return array(
			'ajax'     => $wc ? WC_AJAX::get_endpoint( '%%endpoint%%' ) : admin_url( 'admin-ajax.php?action=%%endpoint%%' ),
			'nonce'    => wp_create_nonce( 'afz' ),
			'freeShip' => (float) afz_opt( 'free_ship', 40 ),
			'currency' => $wc ? html_entity_decode( get_woocommerce_currency_symbol() ) : '£',
			'checkout' => $wc ? wc_get_checkout_url() : '',
			'shop'     => $wc ? get_permalink( wc_get_page_id( 'shop' ) ) : home_url( '/' ),
			'editor'   => self::is_editor(),
			'motion'   => array(
				'preloader' => afz_on( 'preloader' ) && is_front_page(),
				'smooth'    => afz_on( 'smooth' ),
				'cursor'    => afz_on( 'cursor' ),
				'smoke'     => afz_on( 'smoke' ),
			),
			'popup'    => array(
				'on'    => afz_on( 'popup_on' ) && ! afz_is_quiet_page(),
				'delay' => (int) afz_opt( 'popup_delay', 12 ),
			),
			'cookies'  => afz_on( 'cookies_on' ),
			'i18n'     => array(
				'spend'    => __( 'Spend <b>%s</b> more for <b>free UK delivery</b>', 'afazalif' ),
				'unlocked' => __( '<b>You\'ve unlocked free UK delivery ✦</b>', 'afazalif' ),
				'error'    => __( 'Something went wrong. Please try again.', 'afazalif' ),
				'products' => __( 'Products', 'afazalif' ),
				'scents'   => __( 'Scents', 'afazalif' ),
				'none'     => __( 'Nothing matches “%s” yet. Try a scent name like Heaven or Chill.', 'afazalif' ),
				'all'      => __( 'See all %d results', 'afazalif' ),
				'also'     => __( 'You might also like', 'afazalif' ),
				'add'      => __( 'Add to basket', 'afazalif' ),
				'choose'   => __( 'Choose', 'afazalif' ),
			),
		);
	}

	public function head() {
		echo '<meta name="theme-color" content="#0c0b09">' . "\n";
		echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
	}

	public function head_code() {
		$code = (string) afz_opt( 'head_code', '' );
		if ( '' !== trim( $code ) ) {
			echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- saved only by users with unfiltered_html
		}
	}

	/** True once a Trustpilot box is on the page, so the footer adds its loader. */
	private static $tp_used = false;

	/**
	 * The Trustpilot box pasted in AWRELIEF → Trustpilot, rebuilt from its data-* attributes
	 * so the theme matches the section. Empty when no code is saved or the place is switched off.
	 *
	 * @param string $place 'home' or 'product'.
	 * @param string $theme 'dark' or 'light'.
	 */
	public static function trustbox( $place, $theme ) {
		$code = (string) afz_opt( 'tp_code', '' );
		if ( '' === trim( $code ) || ! afz_on( 'tp_' . $place ) || ! preg_match( '/<div\b[^>]*\btrustpilot-widget\b[^>]*>/i', $code, $tag ) ) {
			return '';
		}
		preg_match_all( '/\sdata-([a-z0-9-]+)\s*=\s*(["\'])(.*?)\2/i', $tag[0], $m, PREG_SET_ORDER );
		$attrs = array();
		foreach ( $m as $a ) {
			$attrs[ strtolower( $a[1] ) ] = $a[3];
		}
		if ( empty( $attrs['template-id'] ) || empty( $attrs['businessunit-id'] ) ) {
			return '';
		}
		$attrs['theme']       = $theme;
		$attrs['style-width'] = '100%';
		$link                 = preg_match( '/href\s*=\s*["\'](https:\/\/[a-z.]*trustpilot\.com\/[^"\']+)["\']/i', $code, $h ) ? $h[1] : 'https://uk.trustpilot.com/review/' . preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) );
		$html                 = '';
		foreach ( $attrs as $k => $v ) {
			$html .= ' data-' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		// Trustpilot's free Review Collector only invites reviews, so give shoppers a way to read them too.
		$read = '56278e9abfbbba0bdcd568bc' === $attrs['template-id'] ? '<a class="btn btn--ghost afz-tp__read" href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read our reviews', 'afazalif' ) . ' <span class="btn__icon" aria-hidden="true">→</span></a>' : '';
		self::$tp_used = true;
		return '<div class="afz-tp afz-tp--' . esc_attr( $theme ) . '"><span class="mono afz-tp__label">' . esc_html__( 'Also reviewed on Trustpilot', 'afazalif' ) . '</span>' . $read
			. '<div class="trustpilot-widget afz-tp__box"' . $html . '><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'See our reviews on Trustpilot', 'afazalif' ) . '</a></div></div>';
	}

	/** Loads Trustpilot's script when a box comes near the screen, or 3 seconds after the page has loaded, so it never slows the first paint. */
	public function trustbox_loader() {
		if ( ! self::$tp_used ) {
			return;
		}
		?>
		<script>(function(){var b=document.querySelectorAll('.trustpilot-widget');if(!b.length)return;var d=0;function go(){if(d)return;d=1;var s=document.createElement('script');s.src='https://widget.trustpilot.com/bootstrap/v5/tp.widget.bootstrap.min.js';s.async=true;document.head.appendChild(s);}window.addEventListener('load',function(){setTimeout(go,3000);});if(!('IntersectionObserver' in window))return go();var io=new IntersectionObserver(function(e){for(var i=0;i<e.length;i++){if(e[i].isIntersecting){io.disconnect();go();break;}}},{rootMargin:'800px 0px'});b.forEach(function(el){io.observe(el);});})();</script>
		<?php
	}

	public function body_class( $classes ) {
		$classes[] = 'afz-site';
		if ( afz_on( 'preloader' ) && is_front_page() && ! self::is_editor() ) {
			$classes[] = 'is-loading';
		}
		return $classes;
	}

	public function global_ui() {
		$editor = self::is_editor();
		echo '<div class="afz afz-global">';
		if ( ! $editor && afz_on( 'preloader' ) && is_front_page() ) {
			include AFZ_DIR . 'templates/preloader.php';
		}
		if ( ! $editor ) {
			if ( afz_on( 'cursor' ) ) {
				echo '<div class="cursor is-hidden" aria-hidden="true"><span class="cursor__dot"></span><span class="cursor__ring"><em class="cursor__label"></em></span></div>';
			}
			echo '<div class="scroll-progress" aria-hidden="true"><span></span></div>';
		}
		include AFZ_DIR . 'templates/cart.php';
		include AFZ_DIR . 'templates/search.php';
		// always on the page: the top bar's "Join" opens it on request; "Show the popup" only controls the automatic opening
		if ( ! $editor ) {
			include AFZ_DIR . 'templates/popup.php';
		}
		if ( ! $editor && afz_on( 'cookies_on' ) ) {
			include AFZ_DIR . 'templates/cookies.php';
		}
		echo '</div>';
	}
}

/** Never interrupt checkout, basket or account pages with marketing UI. */
function afz_is_quiet_page() {
	return function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() );
}
