<?php
/**
 * Plugin Name: 网站 SEO 规则 (Noindex & Canonical)
 * Description: 为日期页、搜索页、作者页、标签页及自定义路径添加 noindex 标签；同时优化 canonical 标签（分页指向首页）。
 * Version:     1.0
 * Author:      Your Name
 */

// 防止直接访问
if (!defined('ABSPATH')) {
    exit;
}

// ===================== 1. 设置 noindex 规则（使用 wp_robots 钩子） =====================
add_filter('wp_robots', 'custom_noindex_rules');

/**
 * 根据规则动态添加 noindex 指令
 *
 * @param array $robots
 * @return array
 */
function custom_noindex_rules($robots) {
    // 确保 WordPress 查询函数可用（通常在 wp_robots 执行时已可用，这里做安全防护）
    if (!function_exists('is_tag') || !function_exists('is_search') || 
        !function_exists('is_author') || !function_exists('is_date')) {
        return $robots;
    }

    // 1. 优先检查原生 WordPress 条件
    if (is_tag() || is_search() || is_author() || is_date()) {
        return set_noindex_robots($robots);
    }

    // 2. 自定义 URL 路径匹配（支持正则、前缀、忽略大小写前缀）
    if (isset($_SERVER['REQUEST_URI'])) {
        $raw_uri = $_SERVER['REQUEST_URI'];
        $decoded_uri = rawurldecode($raw_uri); // 解码中文路径等

        // 获取所有匹配规则（支持外部扩展）
        $patterns = get_noindex_url_patterns();

        foreach ($patterns as $pattern) {
            if (match_url_pattern($decoded_uri, $pattern)) {
                return set_noindex_robots($robots);
            }
        }
    }

    // 默认不添加 noindex
    return $robots;
}

/**
 * 设置 noindex 和 follow 指令
 *
 * @param array $robots
 * @return array
 */
function set_noindex_robots($robots) {
    $robots['noindex'] = true;
    $robots['follow']  = true; // 明确允许跟踪链接（可选，默认即为 follow）
    return $robots;
}

/**
 * 获取 noindex 的 URL 匹配规则列表
 * 可通过 'custom_noindex_url_patterns' 过滤器扩展或修改
 *
 * @return array
 */
function get_noindex_url_patterns() {
    $patterns = [
        // 前缀匹配（区分大小写）
        ['type' => 'prefix', 'value' => '/it设备教学'],

        // 前缀匹配（不区分大小写）
        ['type' => 'prefix_ci', 'value' => '/api/'],

        // 正则匹配：分页 /page/数字/
        ['type' => 'regex', 'pattern' => '#^/page/\d+/?#'],

        // 正则匹配：用户页 /user-数字
        ['type' => 'regex', 'pattern' => '#^/user-\d+#'],
        
        ['type' => 'regex', 'pattern' => '#^/wp-json/.+$#']   // 推荐写法，无需转义

        // 你可以在这里添加更多规则，例如：
        // ['type' => 'regex', 'pattern' => '#^/archive/202\d/#' ],
        // ['type' => 'prefix', 'value' => '/temp-downloads/'],
    ];

    /**
     * 允许第三方插件或主题修改规则数组
     *
     * @param array $patterns 规则数组，每个规则必须包含 'type' 和对应的匹配值
     */
    return apply_filters('custom_noindex_url_patterns', $patterns);
}

/**
 * 根据规则类型匹配 URL
 *
 * @param string $uri     已解码的请求 URI
 * @param array  $pattern 规则数组，例如 ['type' => 'prefix', 'value' => '/abc']
 * @return bool
 */
function match_url_pattern($uri, $pattern) {
    if (!isset($pattern['type'])) {
        return false;
    }

    switch ($pattern['type']) {
        case 'prefix':
            return isset($pattern['value']) && strpos($uri, $pattern['value']) === 0;

        case 'prefix_ci':
            return isset($pattern['value']) && stripos($uri, $pattern['value']) === 0;

        case 'regex':
            if (!isset($pattern['pattern'])) {
                return false;
            }
            $regex = $pattern['pattern'];
            // 抑制错误，并检查是否执行成功
            $result = @preg_match($regex, $uri);
            if ($result === false) {
                error_log('Invalid regex pattern in noindex rule: ' . $regex);
                return false;
            }
            return $result === 1;

        default:
            return false;
    }
}

// ===================== 2. 自定义 canonical 标签（分页指向第一页） =====================
// 移除 WordPress 默认的 canonical 输出，避免重复
remove_action('wp_head', 'rel_canonical');

// 添加自定义 canonical 输出，优先级稍高以确保覆盖
add_action('wp_head', 'custom_canonical_for_all_pages', 5);

function custom_canonical_for_all_pages() {
    $canonical_url = '';

    // 情况1：分页（首页或归档的分页，如 /page/2/）
    if (is_paged() && (is_home() || is_category() || is_tag() || is_tax() || 
                       is_author() || is_date() || is_post_type_archive())) {
        // 分页的 canonical 指向第一页
        $canonical_url = get_pagenum_link(1);
    } 
    // 情况2：普通文章或独立页面
    elseif (is_singular()) {
        $canonical_url = get_permalink();
    }
    // 情况3：首页（非分页的首页）
    elseif (is_home()) {
        $canonical_url = home_url('/');
    }
    // 情况4：分类/标签/自定义分类归档（非分页）
    elseif (is_category() || is_tag() || is_tax()) {
        $term = get_queried_object();
        if ($term && !is_wp_error($term)) {
            $canonical_url = get_term_link($term);
        }
    }
    // 情况5：作者归档（非分页）
    elseif (is_author()) {
        $canonical_url = get_author_posts_url(get_queried_object_id());
    }
    // 情况6：日期归档（非分页）
    elseif (is_date()) {
        if (is_day()) {
            $canonical_url = get_day_link(get_query_var('year'), get_query_var('monthnum'), get_query_var('day'));
        } elseif (is_month()) {
            $canonical_url = get_month_link(get_query_var('year'), get_query_var('monthnum'));
        } else {
            $canonical_url = get_year_link(get_query_var('year'));
        }
    }
    // 情况7：搜索页（添加 canonical 指向自身，但会被 noindex 覆盖）
    elseif (is_search()) {
        $canonical_url = get_search_link(get_search_query());
    }
    // 情况8：其他归档（如自定义文章类型归档）
    elseif (is_post_type_archive()) {
        $canonical_url = get_post_type_archive_link(get_query_var('post_type'));
    }

    // 输出 canonical 标签（如果有）
    if (!empty($canonical_url)) {
        echo '<link rel="canonical" href="' . esc_url($canonical_url) . '" />' . "\n";
    }
}

add_filter( 'rest_request_before_callbacks', function( $response, $handler, $request ) {
    // 检查请求是否匹配需要 noindex 的路由
    $route = $request->get_route();
    if ( strpos( $route, '/wp/v2/' ) === 0 ) {
        // 在这里设置一个标志或直接发送头部
        header( 'X-Robots-Tag: noindex' );
    }
    return $response;
}, 10, 3 );

/**
 * 批量处理特定页面的 301 重定向
 * 
 * 使用说明：在 $redirect_rules 数组中按以下格式添加规则：
 *   '旧URL路径（不含域名）' => '新URL完整地址'
 * 
 * 示例：
 *   '/old-page/' => 'https://example.com/new-page/',
 *   '/category/old-cat/' => 'https://example.com/new-cat/',
 */
add_action('template_redirect', function() {
    // ========== 在这里集中配置所有重定向规则 ==========
    $redirect_rules = [
        '/2025/12/05/seo-conflicts-caused-by-using-slim-seo-with-the-sakurairo-theme' => '/seo-conflicts-caused-by-using-slim-seo-with-the-sakurairo-theme/',
        // 以后需要添加新规则，直接在这里往下写即可，例如：
        // '/another-old-slug/' => 'https://xiaozou123.cn/new-target/',
    ];
    // ================================================

    $request_uri = $_SERVER['REQUEST_URI'];

    foreach ($redirect_rules as $old_path => $new_url) {
        // 精确匹配路径开头（支持带查询参数的情况）
        if (strpos($request_uri, $old_path) === 0) {
            wp_redirect($new_url, 301);
            exit;
        }
    }
}, 1); // 优先级设为 1，确保在 redirect_canonical() 之前执行