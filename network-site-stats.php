<?php
/**
 * Plugin Name: Network Site Stats
 * Plugin URI: https://github.com/[your-username]/network-site-stats
 * Description: Hiển thị bảng thống kê các trang web con trong mạng lưới WordPress Multisite. 
 *              Giúp Super Admin theo dõi nhanh tình trạng các site con.
 * Version: 1.0.0
 * Author: [Tên của bạn]
 * Author URI: https://github.com/[your-username]
 * Network: true
 * License: GPL v2 or later
 * Text Domain: network-site-stats
 */

// ============================================================
// BẢO MẬT: Chặn truy cập trực tiếp vào file PHP
// ============================================================
// Nếu ai đó truy cập trực tiếp URL của file này (ví dụ:
// http://localhost/wordpress/wp-content/plugins/network-site-stats/network-site-stats.php)
// thì ABSPATH sẽ không được định nghĩa → plugin dừng lại ngay.
if (!defined('ABSPATH')) {
    exit('Truy cập trực tiếp không được phép.');
}

// ============================================================
// ĐĂNG KÝ MENU trong Network Admin Dashboard
// ============================================================
// Hook 'network_admin_menu' chỉ chạy khi Super Admin vào
// Network Admin Dashboard. Điều này đảm bảo menu plugin
// chỉ xuất hiện ở Network Admin, không xuất hiện ở
// dashboard của từng site con.
add_action('network_admin_menu', 'nss_add_network_menu');

/**
 * Hàm đăng ký trang menu trong Network Admin
 */
function nss_add_network_menu() {
    add_menu_page(
        'Network Site Stats',    // $page_title: Tiêu đề hiển thị trên tab trình duyệt
        'Site Stats',            // $menu_title: Tên hiển thị trên menu sidebar
        'manage_network',        // $capability: Quyền cần có (chỉ Super Admin mới có quyền này)
        'network-site-stats',    // $menu_slug: URL slug (admin.php?page=network-site-stats)
        'nss_render_stats_page', // $callback: Hàm sẽ được gọi để hiển thị nội dung trang
        'dashicons-chart-bar',   // $icon_url: Icon trên menu (dùng Dashicons của WordPress)
        3                        // $position: Vị trí menu (số nhỏ = ở trên, 3 = gần đầu menu)
    );
}

// ============================================================
// ĐĂNG KÝ CSS cho trang admin
// ============================================================
add_action('admin_enqueue_scripts', 'nss_enqueue_styles');

/**
 * Chỉ load CSS khi đang ở trang plugin, tránh ảnh hưởng trang khác
 */
function nss_enqueue_styles($hook) {
    // $hook chứa tên trang hiện tại
    // Chỉ load CSS khi đang ở trang 'toplevel_page_network-site-stats'
    if ($hook !== 'toplevel_page_network-site-stats') {
        return;
    }

    // Thêm CSS inline (không cần file CSS riêng)
    wp_enqueue_style('nss-styles', false);
    wp_add_inline_style('nss-styles', '
        .nss-stats-table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 15px;
        }
        .nss-stats-table th {
            background-color: #23282d;
            color: #ffffff;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
        }
        .nss-stats-table td {
            padding: 10px 15px;
            border-bottom: 1px solid #e1e1e1;
        }
        .nss-stats-table tr:hover td {
            background-color: #f0f6fc;
        }
        .nss-summary-cards {
            display: flex;
            gap: 20px;
            margin: 20px 0;
        }
        .nss-card {
            background: #fff;
            border: 1px solid #c3c4c7;
            border-left: 4px solid #2271b1;
            padding: 15px 20px;
            flex: 1;
        }
        .nss-card h3 {
            margin: 0 0 5px 0;
            font-size: 14px;
            color: #50575e;
        }
        .nss-card .nss-number {
            font-size: 28px;
            font-weight: 700;
            color: #1d2327;
        }
    ');
}

// ============================================================
// HÀM CHÍNH: Hiển thị trang thống kê
// ============================================================
function nss_render_stats_page() {
    // ---------------------------------------------------------
    // BƯỚC 1: Lấy danh sách tất cả các site trong mạng lưới
    // ---------------------------------------------------------
    // Hàm get_sites() là hàm WordPress Multisite API
    // Trả về mảng các đối tượng WP_Site
    // 'number' => 0 nghĩa là lấy TẤT CẢ site, không giới hạn
    $sites = get_sites(array(
        'number' => 0,
    ));

    // Biến tổng hợp để hiển thị summary cards
    $total_sites  = count($sites);
    $total_posts  = 0;
    $total_space  = 0;
    $sites_data   = array(); // Mảng lưu dữ liệu chi tiết từng site

    // ---------------------------------------------------------
    // BƯỚC 2: Duyệt qua từng site, lấy thông tin chi tiết
    // ---------------------------------------------------------
    foreach ($sites as $site) {
        // *** QUAN TRỌNG: switch_to_blog() ***
        // Trong Multisite, mỗi site con có bảng database riêng:
        //   - Site ID 1 (chính): wp_posts, wp_options...
        //   - Site ID 2: wp_2_posts, wp_2_options...
        //   - Site ID 3: wp_3_posts, wp_3_options...
        //
        // Khi gọi switch_to_blog($blog_id), WordPress sẽ:
        //   1. Thay đổi global $wpdb->prefix thành prefix của site đó
        //   2. Các hàm như get_posts(), get_bloginfo() sẽ tự động
        //      truy vấn bảng của site con thay vì site chính
        //
        // Sau khi lấy xong dữ liệu, BẮT BUỘC gọi restore_current_blog()
        // để quay về site chính. Nếu không, các hàm WordPress tiếp theo
        // sẽ vẫn truy vấn bảng của site con → gây lỗi dữ liệu!
        switch_to_blog($site->blog_id);

        // Lấy tên site từ bảng wp_X_options (option_name = 'blogname')
        $blog_name = get_bloginfo('name');

        // Lấy URL site
        $blog_url = get_bloginfo('url');

        // Đếm số bài viết có status = 'publish'
        // wp_count_posts() trả về object với các thuộc tính:
        //   ->publish, ->draft, ->pending, ->private, ->trash...
        $count_obj  = wp_count_posts();
        $post_count = isset($count_obj->publish) ? (int) $count_obj->publish : 0;
        $total_posts += $post_count;

        // Tính dung lượng bộ nhớ đã sử dụng (MB)
        // get_space_used() trả về dung lượng upload của site (đơn vị MB)
        $space_used = 0;
        if (function_exists('get_space_used')) {
            $space_used = get_space_used();
        }
        $total_space += $space_used;

        // Lấy bài viết mới nhất
        $latest_post = get_posts(array(
            'numberposts' => 1,           // Chỉ lấy 1 bài
            'post_status' => 'publish',   // Chỉ bài đã xuất bản
            'orderby'     => 'date',      // Sắp xếp theo ngày
            'order'       => 'DESC',      // Mới nhất trước
        ));

        // Chuẩn bị dữ liệu bài viết mới nhất
        $latest_info = array(
            'title' => '',
            'date'  => '',
        );
        if (!empty($latest_post)) {
            $latest_info['title'] = $latest_post[0]->post_title;
            $latest_info['date']  = get_the_date('d/m/Y H:i', $latest_post[0]);
        }

        // Lưu dữ liệu site vào mảng
        $sites_data[] = array(
            'id'         => $site->blog_id,
            'name'       => $blog_name,
            'url'        => $blog_url,
            'post_count' => $post_count,
            'space_used' => round($space_used, 2),
            'latest'     => $latest_info,
            'registered' => $site->registered,
        );

        // *** BẮT BUỘC: Khôi phục về site chính ***
        restore_current_blog();
    }

    // ---------------------------------------------------------
    // BƯỚC 3: Render HTML
    // ---------------------------------------------------------
    ?>
    <div class="wrap">
        <h1>
            <span class="dashicons dashicons-chart-bar" style="font-size: 30px; margin-right: 10px;"></span>
            Network Site Stats
        </h1>
        <p>Bảng thống kê tổng quan các trang web con trong mạng lưới WordPress Multisite.</p>

        <!-- Summary Cards -->
        <div class="nss-summary-cards">
            <div class="nss-card">
                <h3>Tổng số Site</h3>
                <div class="nss-number"><?php echo esc_html($total_sites); ?></div>
            </div>
            <div class="nss-card">
                <h3>Tổng số Bài viết</h3>
                <div class="nss-number"><?php echo esc_html($total_posts); ?></div>
            </div>
            <div class="nss-card">
                <h3>Tổng dung lượng</h3>
                <div class="nss-number"><?php echo esc_html(round($total_space, 2)); ?> MB</div>
            </div>
        </div>

        <!-- Bảng thống kê chi tiết -->
        <table class="nss-stats-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Tên Site</th>
                    <th>URL</th>
                    <th>Số bài viết</th>
                    <th>Dung lượng (MB)</th>
                    <th>Ngày tạo</th>
                    <th>Bài đăng mới nhất</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sites_data as $data) : ?>
                    <tr>
                        <td><?php echo esc_html($data['id']); ?></td>
                        <td><strong><?php echo esc_html($data['name']); ?></strong></td>
                        <td>
                            <a href="<?php echo esc_url($data['url']); ?>" target="_blank">
                                <?php echo esc_html($data['url']); ?>
                            </a>
                        </td>
                        <td><?php echo esc_html($data['post_count']); ?></td>
                        <td><?php echo esc_html($data['space_used']); ?></td>
                        <td><?php echo esc_html(date('d/m/Y', strtotime($data['registered']))); ?></td>
                        <td>
                            <?php if (!empty($data['latest']['title'])) : ?>
                                <?php echo esc_html($data['latest']['title']); ?>
                                <br>
                                <small style="color: #666;">
                                    <?php echo esc_html($data['latest']['date']); ?>
                                </small>
                            <?php else : ?>
                                <em style="color: #999;">Chưa có bài viết</em>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Footer -->
        <p style="margin-top: 20px; color: #666; font-size: 12px;">
            Plugin được phát triển bởi [Tên của bạn] | Phiên bản 1.0.0
        </p>
    </div>
    <?php
}