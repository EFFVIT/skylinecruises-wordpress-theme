<?php
/**
 * Theme setup: enqueue styles/fonts, register block patterns from /patterns/*.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * filemtime() of the actual file, not a hand-maintained version string — a static '0.1.0' left
 * unbumped is exactly what let a browser keep serving a stale cached copy of patterns.css after
 * an edit (real incident, 2026-08-24: the route-map CSS shipped correctly to the server but a
 * visitor's browser kept the old cached stylesheet since the URL's ?ver= never changed). Deriving
 * the version from the file's own mtime means every future edit auto-busts the cache, the same
 * "fix the class of bug, not the instance" approach used for the core block-restructuring filters
 * above — never hardcode a version string for theme-owned CSS/JS again.
 */
function skyline_asset_version( $relative_path ) {
	$file = get_template_directory() . $relative_path;
	return file_exists( $file ) ? filemtime( $file ) : '0.1.0';
}

/**
 * Footer widget areas — the header's mega-menu (site-header.php: tabs/list/simple dropdowns,
 * icon badges, per-item descriptions, flyouts, its own mobile-accordion duplicate) stays
 * code-only per explicit decision (2026-09-15): it can't be represented as a widget without
 * rebuilding it and losing that functionality. The footer has no such complexity — logo+contact,
 * three plain link columns, a copyright line — so it moves to real wp-admin-editable widget
 * areas instead. template-parts/site-footer.php falls back to today's hardcoded markup via
 * is_active_sidebar() until each area actually has a widget in it, so nothing changes visually
 * until someone edits Appearance > Widgets.
 *
 * 1k5mmqq0f28 (footer rearrange): contact info moved out of the brand block into its own "Get in
 * Touch" column, so footer-brand is now logo + tagline only and footer-contact is new; the
 * copyright line got its own area too (footer-copyright), so every footer text is editable here.
 */
add_action( 'widgets_init', function () {
	$areas = [
		'footer-brand'      => [ 'Footer: Brand', 'Logo and the line under it (top left).' ],
		'footer-contact'    => [ 'Footer: Get in Touch', 'Heading, phone, email, address and social icons (top, second column).' ],
		'footer-services'   => [ 'Footer: Our Services', 'Heading + links (bottom left). A Navigation Menu widget is easiest.' ],
		'footer-quicklinks' => [ 'Footer: Quick Links', 'Heading + links (bottom, second column). A Navigation Menu widget is easiest.' ],
		'footer-legal'      => [ 'Footer: Legal', 'The centered row of legal links. Leave the widget title empty.' ],
		'footer-copyright'  => [ 'Footer: Copyright', 'The line at the very bottom. Leave the widget title empty; [skyline_year] prints the current year.' ],
		// Not a footer column, but the same idea: the newsletter band above the footer on every page.
		'newsletter'        => [ 'Newsletter (above footer)', 'Heading, text and the signup form ([code_snippet id=21]) on the photo band above the footer, on every page. Leave the widget title empty. Background photo: Appearance > Customize > Newsletter.' ],
	];
	foreach ( $areas as $id => [ $name, $where ] ) {
		register_sidebar( [
			'id'            => $id,
			'name'          => $name,
			'description'   => $where . ' Empty = falls back to the theme default.',
			'before_widget' => '',
			'after_widget'  => '',
			'before_title'  => '<h4>',
			'after_title'   => '</h4>',
		] );
	}
} );

// Newsletter band background photo, editable in Appearance > Customize > Newsletter. A widget can't
// set a section background, so this one setting lives in the Customizer; empty = the theme photo.
add_action( 'customize_register', function ( $wp_customize ) {
	$wp_customize->add_section( 'skyline_newsletter', [
		'title'       => 'Newsletter',
		'description' => 'The photo band above the footer. Its heading, text and form are in Appearance > Widgets > Newsletter (above footer).',
		'priority'    => 160,
	] );
	$wp_customize->add_setting( 'newsletter_bg_image', [
		'default'           => '',
		'sanitize_callback' => 'esc_url_raw',
	] );
	$wp_customize->add_control( new WP_Customize_Image_Control( $wp_customize, 'newsletter_bg_image', [
		'label'   => 'Background photo',
		'section' => 'skyline_newsletter',
	] ) );
} );

// [skyline_year] -> current year, so the copyright widget never needs a yearly edit.
add_shortcode( 'skyline_year', function () {
	return esc_html( wp_date( 'Y' ) );
} );

function skyline_enqueue_assets() {
	wp_enqueue_style(
		'skyline-google-fonts',
		'https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;1,400&family=Poppins:ital,wght@0,400;0,500;0,700&family=Lato:wght@400&family=Montserrat:wght@400&display=swap',
		[],
		null
	);
	wp_enqueue_style( 'skyline-tokens', get_template_directory_uri() . '/assets/css/tokens.css', [], skyline_asset_version( '/assets/css/tokens.css' ) );
	wp_enqueue_style( 'skyline-patterns', get_template_directory_uri() . '/assets/css/patterns.css', [ 'skyline-tokens' ], skyline_asset_version( '/assets/css/patterns.css' ) );
	// Mobile breakpoints, loaded LAST and depending on both of the above so its overrides always
	// win the cascade without needing !important anywhere except the handful of spots fighting an
	// inline style attribute (see mobile.css's own header comment). Every desktop pattern in this
	// theme is authored at full 1713px scale with hardcoded --side-margin/80px paddings and fixed
	// px widths on flex/grid children (620px feature icons, 560px checklist photos, etc.) — none
	// of that shrinks on its own, so this file is where every section actually becomes responsive.
	wp_enqueue_style( 'skyline-mobile', get_template_directory_uri() . '/assets/css/mobile.css', [ 'skyline-tokens', 'skyline-patterns' ], skyline_asset_version( '/assets/css/mobile.css' ) );

	// Site-wide, every page: nav dropdown touch/keyboard support + scroll-reveal section
	// animations + sticky header on scroll. All degrade gracefully with no JS (dropdowns still
	// work via CSS :hover, sections just render already-visible instead of animating in, header
	// just stays in its normal overlaid-on-hero position instead of pinning on scroll).
	// FareHarbor's own "auto-lightframe" embed script -- confirmed on live (skylinecruises.com):
	// once loaded, it automatically intercepts any <a href> pointing at a fareharbor.com/embeds/
	// booking URL and opens it in a popup overlay instead of a normal navigation. No custom JS of
	// ours is involved; this is FareHarbor's own hosted script, same URL live uses verbatim.
	// Enqueued site-wide (not conditional on page content) since the header's "Book Now" button --
	// which needs this behavior -- is injected on every page.
	wp_enqueue_script( 'fareharbor-autolightframe', 'https://fareharbor.com/embeds/api/v1/?autolightframe=yes', [], null, true );

	wp_enqueue_script( 'skyline-nav-menu', get_template_directory_uri() . '/assets/js/nav-menu.js', [], skyline_asset_version( '/assets/js/nav-menu.js' ), true );
	wp_enqueue_script( 'skyline-mobile-nav', get_template_directory_uri() . '/assets/js/mobile-nav.js', [], skyline_asset_version( '/assets/js/mobile-nav.js' ), true );
	wp_enqueue_script( 'skyline-scroll-reveal', get_template_directory_uri() . '/assets/js/scroll-reveal.js', [], skyline_asset_version( '/assets/js/scroll-reveal.js' ), true );
	wp_enqueue_script( 'skyline-sticky-header', get_template_directory_uri() . '/assets/js/sticky-header.js', [], skyline_asset_version( '/assets/js/sticky-header.js' ), true );

	// GHL form embed — site-wide, not conditional on post_content, because template-parts/
	// newsletter-cta.php (the newsletter signup form) is injected on every page via
	// page.php/single.php/index.php/home.php regardless of that page's own content, so a
	// post_content-based check (like route-map/testimonial-marquee below) would miss it on
	// every page that has no OTHER .ghl-form-embed placeholder of its own.
	wp_enqueue_script( 'skyline-ghl-form-embed', get_template_directory_uri() . '/assets/js/ghl-form-embed.js', [], skyline_asset_version( '/assets/js/ghl-form-embed.js' ), true );

	// Route Map pattern (Public Cruise Service pages only) embeds a real Leaflet/OpenStreetMap
	// map — self-hosted (not a CDN) so the page never depends on a third party being up. Only
	// enqueued on pages that actually contain the pattern's markup, not site-wide.
	if ( is_singular() && is_a( get_post(), 'WP_Post' ) && str_contains( get_post()->post_content, 'route-map__canvas' ) ) {
		wp_enqueue_style( 'leaflet', get_template_directory_uri() . '/assets/vendor/leaflet/leaflet.css', [], '1.9.4' );
		wp_enqueue_script( 'leaflet', get_template_directory_uri() . '/assets/vendor/leaflet/leaflet.js', [], '1.9.4', true );
		wp_enqueue_script( 'skyline-route-map', get_template_directory_uri() . '/assets/js/route-map.js', [ 'leaflet' ], skyline_asset_version( '/assets/js/route-map.js' ), true );
	}

	// Testimonial marquee (About/Info "Clients & Testimonials" page) — same conditional-enqueue
	// pattern as route-map above: only load it on pages that actually contain the pattern.
	if ( is_singular() && is_a( get_post(), 'WP_Post' ) && str_contains( get_post()->post_content, 'testimonial-quote__grid' ) ) {
		wp_enqueue_script( 'skyline-testimonial-marquee', get_template_directory_uri() . '/assets/js/testimonial-marquee.js', [], skyline_asset_version( '/assets/js/testimonial-marquee.js' ), true );
	}

	// Gallery lightbox (bioPhotoGallery()'s photo grid, e.g. Captain Arnold Wonsever, Picture
	// Gallery pages) — same conditional-enqueue pattern as route-map/testimonial-marquee above.
	if ( is_singular() && is_a( get_post(), 'WP_Post' ) && str_contains( get_post()->post_content, 'bio-photo-gallery__gallery' ) ) {
		wp_enqueue_script( 'skyline-gallery-lightbox', get_template_directory_uri() . '/assets/js/gallery-lightbox.js', [], skyline_asset_version( '/assets/js/gallery-lightbox.js' ), true );
	}

}
add_action( 'wp_enqueue_scripts', 'skyline_enqueue_assets' );

/**
 * This theme has its own complete design system (tokens.css + patterns.css) for every block
 * used on the front end — WordPress core's own block CSS should never be relied on.
 *
 * First pass at this (dequeuing just the 'wp-block-library' handle) turned out to be incomplete:
 * since WP 6.3, core splits each block's CSS into its OWN small stylesheet/inline snippet
 * (`wp-block-group-inline-css`, `wp-block-buttons-inline-css`, etc. — one per block TYPE actually
 * used on the page) instead of one bundle, specifically so unused blocks' CSS never loads. That
 * splitting is controlled by `should_load_separate_core_block_assets` — forcing it false collapses
 * everything back into the single legacy bundle, which the dequeue below then correctly removes
 * in one place again. Separately, `wp_enqueue_global_styles()` prints its own
 * `global-styles-inline-css` block directly rather than through a dequeue-able style call in the
 * normal way it appeared to; removing the action outright (both hook points core uses) is more
 * reliable than trying to dequeue after the fact.
 */
add_filter( 'should_load_separate_core_block_assets', '__return_false' );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );

/**
 * Beyond styles: WordPress also RESTRUCTURES the actual saved HTML of every block at render time
 * (found by direct inspection of live output, traced to wp-includes/block-supports/layout.php):
 * - wp_render_layout_support_flag() injects "is-layout-flow"/"is-layout-flex" classes into
 *   whatever it heuristically decides is each block's root element — with our patterns' hand-
 *   nested custom divs inside a single wp:group comment (not the flat structure Gutenberg itself
 *   would author), that heuristic picks the WRONG element, e.g. landing classes on .hero__content
 *   three levels deep instead of the actual block root. That's what put the School Events H1
 *   outside the hero card entirely.
 * - wp_restore_group_inner_container() is what inserts the .wp-block-group__inner-container
 *   wrapper in the first place (the thing that broke every multi-column layout earlier).
 * - wp_restore_image_outer_container() does the same for core/image.
 * Removing these three outright stops WordPress from touching our static markup at all, which is
 * more correct than continuing to patch around whatever it decides to restructure next.
 */
remove_filter( 'render_block', 'wp_render_layout_support_flag', 10 );
remove_filter( 'render_block_core/group', 'wp_restore_group_inner_container', 10 );
remove_filter( 'render_block_core/image', 'wp_restore_image_outer_container', 10 );

function skyline_dequeue_core_block_styles() {
	wp_dequeue_style( 'wp-block-library' );
	wp_dequeue_style( 'wp-block-library-theme' );
	wp_dequeue_style( 'global-styles' );
	wp_dequeue_style( 'classic-theme-styles' );
}
add_action( 'wp_enqueue_scripts', 'skyline_dequeue_core_block_styles', 100 );

function skyline_theme_support() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'align-wide' );
}
add_action( 'after_setup_theme', 'skyline_theme_support' );

/**
 * Register one custom pattern category, then register every pattern in /patterns/*.php.
 * Each pattern file returns an array: ['title' => ..., 'description' => ..., 'content' => <block markup>].
 * Keeping patterns as real registered block patterns means they're available in the block-inserter
 * UI for manual editing, not just something the bulk REST API script knows about.
 */
function skyline_register_block_patterns() {
	if ( function_exists( 'register_block_pattern_category' ) ) {
		register_block_pattern_category( 'skyline-sections', [ 'label' => __( 'Skyline Sections', 'skyline-cruises' ) ] );
	}

	$patterns_dir = get_template_directory() . '/patterns';
	if ( ! is_dir( $patterns_dir ) ) {
		return;
	}

	foreach ( glob( $patterns_dir . '/*.php' ) as $file ) {
		$slug    = basename( $file, '.php' );
		$pattern = include $file;

		if ( ! is_array( $pattern ) || empty( $pattern['content'] ) ) {
			continue;
		}

		$pattern['categories'] = $pattern['categories'] ?? [ 'skyline-sections' ];

		register_block_pattern( 'skyline/' . $slug, $pattern );
	}
}
add_action( 'init', 'skyline_register_block_patterns' );

/**
 * [skyline_latest_posts] — homepage "Notes From the Deck" section, real posts instead of fabricated
 * teasers. The homepage's own build-pages.js blogTeasers() composer hardcoded 3 made-up post
 * previews with every "Read More" pointing at the /notes-from-the-deck/ archive -- accurate when
 * this interior-pages project was built (no real WP `post` entities existed yet in this project),
 * stale now that the separate 343-post blog migration happened. Pulls the 3 real latest posts with
 * real featured images and real per-post permalinks. Same .blog-teasers__grid/__card markup the
 * composer already produces, so patterns.css needs no changes.
 */
function skyline_latest_posts_shortcode() {
	$query = new WP_Query( [
		'post_type'           => 'post',
		'posts_per_page'      => 3,
		'post_status'         => 'publish',
		'ignore_sticky_posts' => true,
	] );

	if ( ! $query->have_posts() ) {
		wp_reset_postdata();
		return '';
	}

	ob_start();
	?>
	<div class="blog-teasers__grid">
		<?php while ( $query->have_posts() ) : $query->the_post(); ?>
			<div class="blog-teasers__card">
				<?php if ( has_post_thumbnail() ) : ?>
					<?php the_post_thumbnail( 'large' ); ?>
				<?php endif; ?>
				<div class="blog-teasers__body">
					<span class="blog-teasers__date"><?php echo esc_html( get_the_date() ); ?></span>
					<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
					<p><?php echo esc_html( wp_trim_words( get_the_excerpt(), 22 ) ); ?></p>
					<a href="<?php the_permalink(); ?>">Read More &rarr;</a>
				</div>
			</div>
		<?php endwhile; ?>
	</div>
	<a class="btn btn-outline-navy blog-teasers__view-more" href="<?php echo esc_url( home_url( '/notes-from-the-deck/' ) ); ?>">View More Blogs</a>
	<?php
	wp_reset_postdata();
	return ob_get_clean();
}
add_shortcode( 'skyline_latest_posts', 'skyline_latest_posts_shortcode' );
