<?php
/**
 * Plugin Name: Rahno Online Exams
 * Description: Manage and display Rahno exams with PDF question booklets.
 * Version: 1.0.3
 * Author: Rahno
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rahno-online-exams
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rahno_Online_Exams {
	const POST_TYPE       = 'rahno_exam';
	const META_PDF        = '_rahno_pdf';
	const META_KIND       = '_rahno_kind';
	const META_SCOPE      = '_rahno_scope';
	const META_SUBJECTS   = '_rahno_subjects';

	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_media' ) );
		add_shortcode( 'rahno_exams', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_styles' ) );
	}

	public function register_post_type() {
		$labels = array(
			'name'          => 'آزمون‌های راه نو',
			'singular_name' => 'آزمون راه نو',
			'add_new'       => 'افزودن آزمون',
			'add_new_item'  => 'افزودن آزمون جدید',
			'edit_item'     => 'ویرایش آزمون',
			'menu_name'     => 'آزمون‌های راه نو',
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'        => $labels,
				'public'        => false,
				'show_ui'       => true,
				'show_in_menu'  => true,
				'menu_icon'     => 'dashicons-welcome-learn-more',
				'supports'      => array( 'title', 'editor' ),
				'capability_type' => 'post',
				'map_meta_cap'  => true,
			)
		);
	}

	public function add_meta_box() {
		add_meta_box(
			'rahno_exam_details',
			'مشخصات آزمون',
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( 'rahno_save_exam', 'rahno_exam_nonce' );

		$pdf      = get_post_meta( $post->ID, self::META_PDF, true );
		$kind     = get_post_meta( $post->ID, self::META_KIND, true );
		$scope    = get_post_meta( $post->ID, self::META_SCOPE, true );
		$subjects = get_post_meta( $post->ID, self::META_SUBJECTS, true );

		if ( empty( $kind ) ) {
			$kind = 'test';
		}
		if ( empty( $scope ) ) {
			$scope = 'single';
		}
		?>
		<p>
			<label for="rahno_kind"><strong>نوع آزمون</strong></label><br />
			<select name="rahno_kind" id="rahno_kind">
				<option value="test" <?php selected( $kind, 'test' ); ?>>تستی</option>
				<option value="essay" <?php selected( $kind, 'essay' ); ?>>تشریحی</option>
				<option value="mixed" <?php selected( $kind, 'mixed' ); ?>>ترکیبی (تستی و تشریحی)</option>
			</select>
		</p>
		<p>
			<label for="rahno_scope"><strong>محدوده آزمون</strong></label><br />
			<select name="rahno_scope" id="rahno_scope">
				<option value="single" <?php selected( $scope, 'single' ); ?>>تک‌درس</option>
				<option value="multi" <?php selected( $scope, 'multi' ); ?>>چنددرس</option>
			</select>
		</p>
		<p>
			<label for="rahno_subjects"><strong>نام درس یا درس‌ها</strong></label><br />
			<input type="text" class="widefat" name="rahno_subjects" id="rahno_subjects"
				value="<?php echo esc_attr( $subjects ); ?>" placeholder="مثلاً ریاضی، علوم، فارسی" />
		</p>
		<p><strong>فایل PDF سؤالات</strong></p>
		<input type="hidden" name="rahno_pdf" id="rahno_pdf" value="<?php echo esc_url( $pdf ); ?>" />
		<button type="button" class="button" id="rahno_choose_pdf">انتخاب یا بارگذاری PDF</button>
		<span id="rahno_pdf_name">
			<?php
			echo $pdf ? esc_html( wp_basename( wp_parse_url( $pdf, PHP_URL_PATH ) ) ) : esc_html( 'فایلی انتخاب نشده است' );
			?>
		</span>
		<?php if ( $pdf ) : ?>
			<p><a href="<?php echo esc_url( $pdf ); ?>" target="_blank" rel="noopener noreferrer">مشاهده فایل فعلی</a></p>
		<?php endif; ?>
		<p class="description">در این نسخه پاسخ‌برگ و محدودیت زمانی وجود ندارد؛ آزمون به‌صورت فایل PDF نمایش داده می‌شود.</p>
		<?php
	}

	public function enqueue_admin_media( $hook ) {
		$screen = get_current_screen();

		if ( ! $screen || self::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		wp_enqueue_media();
		wp_add_inline_script(
			'jquery',
			"jQuery(function($){
				$('#rahno_choose_pdf').on('click', function(e){
					e.preventDefault();
					var frame = wp.media({
						title: 'انتخاب فایل PDF آزمون',
						button: { text: 'استفاده از فایل' },
						library: { type: 'application/pdf' },
						multiple: false
					});
					frame.on('select', function(){
						var item = frame.state().get('selection').first().toJSON();
						$('#rahno_pdf').val(item.url);
						$('#rahno_pdf_name').text(item.filename || item.url);
					});
					frame.open();
				});
			});"
		);
	}

	public function save_meta( $post_id ) {
		if ( ! isset( $_POST['rahno_exam_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['rahno_exam_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'rahno_save_exam' ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$kind = isset( $_POST['rahno_kind'] ) ? sanitize_key( wp_unslash( $_POST['rahno_kind'] ) ) : 'test';
		if ( ! in_array( $kind, array( 'test', 'essay', 'mixed' ), true ) ) {
			$kind = 'test';
		}

		$scope = isset( $_POST['rahno_scope'] ) ? sanitize_key( wp_unslash( $_POST['rahno_scope'] ) ) : 'single';
		if ( ! in_array( $scope, array( 'single', 'multi' ), true ) ) {
			$scope = 'single';
		}

		$pdf = isset( $_POST['rahno_pdf'] ) ? esc_url_raw( wp_unslash( $_POST['rahno_pdf'] ) ) : '';
		$subjects = isset( $_POST['rahno_subjects'] ) ? sanitize_text_field( wp_unslash( $_POST['rahno_subjects'] ) ) : '';

		update_post_meta( $post_id, self::META_KIND, $kind );
		update_post_meta( $post_id, self::META_SCOPE, $scope );
		update_post_meta( $post_id, self::META_PDF, $pdf );
		update_post_meta( $post_id, self::META_SUBJECTS, $subjects );
	}

	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'count' => 20 ), $atts, 'rahno_exams' );
		$count = max( 1, min( 100, absint( $atts['count'] ) ) );

		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $count,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( ! $query->have_posts() ) {
			return '<div class="rahno-empty">در حال حاضر آزمونی منتشر نشده است.</div>';
		}

		$output = '<div class="rahno-exams">';

		while ( $query->have_posts() ) {
			$query->the_post();
			$post_id = get_the_ID();
			$pdf = get_post_meta( $post_id, self::META_PDF, true );
			$kind = get_post_meta( $post_id, self::META_KIND, true );
			$scope = get_post_meta( $post_id, self::META_SCOPE, true );
			$subjects = get_post_meta( $post_id, self::META_SUBJECTS, true );

			$kind_labels = array(
				'test'  => 'تستی',
				'essay' => 'تشریحی',
				'mixed' => 'تستی و تشریحی',
			);
			$kind_label = isset( $kind_labels[ $kind ] ) ? $kind_labels[ $kind ] : 'آزمون';
			$scope_label = ( 'multi' === $scope ) ? 'چنددرس' : 'تک‌درس';

			$output .= '<article class="rahno-exam-card">';
			$output .= '<h3>' . esc_html( get_the_title() ) . '</h3>';
			$output .= '<div class="rahno-exam-meta">' . esc_html( $kind_label ) . ' | ' . esc_html( $scope_label );

			if ( $subjects ) {
				$output .= ' | ' . esc_html( $subjects );
			}
			$output .= '</div>';

			$content = get_the_content();
			if ( $content ) {
				$filtered_content = apply_filters( 'the_content', $content );
				$output .= '<div class="rahno-exam-description">' . wp_kses_post( $filtered_content ) . '</div>';
			}

			if ( $pdf ) {
				$output .= '<p><a class="rahno-pdf-button" href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener noreferrer">مشاهده / دریافت دفترچه آزمون (PDF)</a></p>';
			} else {
				$output .= '<p class="rahno-no-pdf">فایل سؤال هنوز بارگذاری نشده است.</p>';
			}

			$output .= '</article>';
		}

		$output .= '</div>';
		wp_reset_postdata();

		return $output;
	}

	public function enqueue_frontend_styles() {
		$css = '
			.rahno-exams{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;direction:rtl}
			.rahno-exam-card{border:1px solid #e2e8f0;border-radius:12px;padding:18px;background:#fff;box-shadow:0 3px 12px rgba(0,0,0,.04)}
			.rahno-exam-card h3{margin:0 0 10px;font-size:20px}
			.rahno-exam-meta{font-size:14px;color:#52606d;margin-bottom:12px}
			.rahno-pdf-button{display:inline-block;background:#176b55;color:#fff!important;padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:600}
			.rahno-pdf-button:hover{opacity:.9}
			.rahno-exam-description{line-height:1.9}
		';
		wp_register_style( 'rahno-online-exams', false, array(), '1.0.2' );
		wp_enqueue_style( 'rahno-online-exams' );
		wp_add_inline_style( 'rahno-online-exams', $css );
	}
}

new Rahno_Online_Exams();
