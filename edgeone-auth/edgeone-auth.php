<?php
/**
 * Plugin Name: EdgeOne Gutenberg Authentication (Universal)
 * Description: EdgeOne 鉴权 (方式A) + 强制尺寸控制。支持图片和视频区块，默认服务端直出签名 + 过期自动续签，兼顾首屏性能与页面缓存。
 * Version: 1.7
 * Author: Marukon
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'EDGEONE_AUTH_VERSION', '1.7' );

require_once __DIR__ . '/signing.php';

// =================================================================
// 1. 后台设置 (密钥与缓存兼容配置)
// =================================================================

function edgeone_sanitize_mode( $val ) {
    return ( $val === 'client' ) ? 'client' : 'hybrid';
}

function edgeone_sanitize_checkbox( $val ) {
    return ( $val === '1' || $val === 1 || $val === true ) ? '1' : '0';
}

function edgeone_register_settings() {
    register_setting( 'edgeone_auth_options', 'edgeone_secret_key', array(
        'sanitize_callback' => 'sanitize_text_field',
    ) );
    register_setting( 'edgeone_auth_options', 'edgeone_auth_mode', array(
        'sanitize_callback' => 'edgeone_sanitize_mode',
        'default'           => 'hybrid',
    ) );
    register_setting( 'edgeone_auth_options', 'edgeone_home_server_sign', array(
        'sanitize_callback' => 'edgeone_sanitize_checkbox',
        'default'           => '1',
    ) );
    register_setting( 'edgeone_auth_options', 'edgeone_auth_param', array(
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => 'token',
    ) );
    register_setting( 'edgeone_auth_options', 'edgeone_auth_ttl', array(
        'sanitize_callback' => 'absint',
        'default'           => 900,
    ) );
    register_setting( 'edgeone_auth_options', 'edgeone_allowed_domains', array(
        'sanitize_callback' => 'sanitize_textarea_field',
        'default'           => '',
    ) );

    add_settings_section( 'edgeone_main_section', '基础配置', null, 'edgeone-auth-settings' );
    add_settings_field( 'edgeone_secret_key', '鉴权密钥 (Secret Key)', 'edgeone_secret_key_callback', 'edgeone-auth-settings', 'edgeone_main_section' );
    add_settings_field( 'edgeone_auth_mode', '签名方式', 'edgeone_auth_mode_callback', 'edgeone-auth-settings', 'edgeone_main_section' );
    add_settings_field( 'edgeone_home_server_sign', '首页服务端直出优化', 'edgeone_home_server_sign_callback', 'edgeone-auth-settings', 'edgeone_main_section' );
    add_settings_field( 'edgeone_auth_param', '鉴权参数名称', 'edgeone_auth_param_callback', 'edgeone-auth-settings', 'edgeone_main_section' );
    add_settings_field( 'edgeone_auth_ttl', '有效时长 (秒)', 'edgeone_auth_ttl_callback', 'edgeone-auth-settings', 'edgeone_main_section' );
    add_settings_field( 'edgeone_allowed_domains', '鉴权域名白名单 (选填)', 'edgeone_allowed_domains_callback', 'edgeone-auth-settings', 'edgeone_main_section' );
}
add_action( 'admin_init', 'edgeone_register_settings' );

function edgeone_secret_key_callback() {
    $value = get_option( 'edgeone_secret_key', '' );
    echo '<input type="text" name="edgeone_secret_key" value="' . esc_attr( $value ) . '" class="regular-text" />';
    echo '<p class="description">请输入腾讯云 EdgeOne 鉴权配置中的主密钥。</p>';
}

function edgeone_auth_mode_callback() {
    $value = get_option( 'edgeone_auth_mode', 'hybrid' );
    if ( $value !== 'client' ) {
        $value = 'hybrid';
    }
    echo '<label style="display:block;margin-bottom:6px;"><input type="radio" name="edgeone_auth_mode" value="hybrid" ' . checked( 'hybrid', $value, false ) . ' /> <strong>服务端直出签名 + 过期自动续签（推荐，性能最佳）</strong></label>';
    echo '<p class="description" style="margin:0 0 10px 22px;">HTML 直接输出签名地址，不影响首页与文章 LCP 加载，正常有效期内零 JS 下载与零 admin-ajax 请求；仅当缓存页超过有效期或资源失败时才按需加载脚本续签。</p>';
    echo '<label style="display:block;margin-bottom:6px;"><input type="radio" name="edgeone_auth_mode" value="client" ' . checked( 'client', $value, false ) . ' /> <strong>纯前端按需批量签发（适合超长整页缓存）</strong></label>';
    echo '<p class="description" style="margin:0 0 0 22px;">HTML 不直接输出签名 URL，全部在浏览器端按需批量签发，可避免缓存过期产生任何 403 请求。</p>';
}

function edgeone_home_server_sign_callback() {
    $value = get_option( 'edgeone_home_server_sign', '1' );
    echo '<label><input type="checkbox" name="edgeone_home_server_sign" value="1" ' . checked( '1', $value, false ) . ' /> 在“纯前端按需签发”模式下，首页仍使用服务端直出签名 + 过期自动续签</label>';
    echo '<p class="description">确保首页（文章列表/首屏封面图）无需等待 JS 与 AJAX 即可直接加载，优化首页 LCP。（混合模式下全站均已默认启用。）</p>';
}

function edgeone_auth_param_callback() {
    $value = get_option( 'edgeone_auth_param', 'token' );
    if ( $value === '' ) {
        $value = 'token';
    }
    echo '<input type="text" name="edgeone_auth_param" value="' . esc_attr( $value ) . '" class="regular-text" style="width:160px;" placeholder="token" />';
    echo '<p class="description">需与 EdgeOne 控制台“方式 A”配置的鉴权参数名称一致，默认为 <code>token</code>。</p>';
}

function edgeone_auth_ttl_callback() {
    $value = absint( get_option( 'edgeone_auth_ttl', 900 ) );
    if ( $value < 60 ) {
        $value = 900;
    }
    echo '<input type="number" name="edgeone_auth_ttl" value="' . esc_attr( $value ) . '" min="60" step="1" style="width:110px;" />';
    echo '<p class="description">需与 EdgeOne 控制台设置一致（默认 <code>900</code> 秒）。开启缓存兼容后，页面 HTML 不再写入临时签名，前端会在显示或播放时批量请求实时签名。</p>';
}

function edgeone_allowed_domains_callback() {
    $value = get_option( 'edgeone_allowed_domains', '' );
    echo '<textarea name="edgeone_allowed_domains" rows="2" cols="50" class="large-text" style="max-width:450px;" placeholder="例如: cdn.example.com, *.assets.example.com（留空则对开启了鉴权开关的区块全部签名）">' . esc_textarea( $value ) . '</textarea>';
    echo '<p class="description">多个域名可用英文逗号、空格或换行分隔；支持通配符前缀如 <code>*.example.com</code>。</p>';
}

function edgeone_add_options_page() {
    add_options_page( 'EdgeOne 鉴权', 'EdgeOne Auth', 'manage_options', 'edgeone-auth-settings', 'edgeone_render_options_page' );
}
add_action( 'admin_menu', 'edgeone_add_options_page' );

function edgeone_render_options_page() {
    ?>
    <div class="wrap"><h1>EdgeOne 鉴权设置</h1><form action="options.php" method="post"><?php settings_fields( 'edgeone_auth_options' ); do_settings_sections( 'edgeone-auth-settings' ); submit_button(); ?></form></div>
    <?php
}

// =================================================================
// 2. 古腾堡编辑器 (JS - 图片和视频通用控件)
// =================================================================

function edgeone_enqueue_block_editor_assets() {
    wp_enqueue_script(
        'edgeone-block-script',
        plugins_url( 'editor.js', __FILE__ ),
        array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-hooks', 'wp-compose' ),
        EDGEONE_AUTH_VERSION,
        true
    );
}
add_action( 'enqueue_block_editor_assets', 'edgeone_enqueue_block_editor_assets' );

// =================================================================
// 3. 区块渲染 (尺寸注入 + 缓存安全凭据标记)
// =================================================================

function edgeone_render_filter( $content, $block ) {
    if ( $block['blockName'] !== 'core/image' && $block['blockName'] !== 'core/video' ) {
        return $content;
    }

    if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
        return $content;
    }

    $tags     = new WP_HTML_Tag_Processor( $content );
    $tag_name = ( $block['blockName'] === 'core/image' ) ? 'img' : 'video';

    if ( $tags->next_tag( array( 'tag_name' => $tag_name ) ) ) {

        // --- 1. 处理强制尺寸 ---
        $w = isset( $block['attrs']['edgeoneWidth'] ) ? trim( $block['attrs']['edgeoneWidth'] ) : '';
        $h = isset( $block['attrs']['edgeoneHeight'] ) ? trim( $block['attrs']['edgeoneHeight'] ) : '';

        if ( ! empty( $w ) || ! empty( $h ) ) {
            $style_parts = array();

            if ( ! empty( $w ) ) {
                $tags->set_attribute( 'width', $w );
                $w_css         = is_numeric( $w ) ? $w . 'px' : $w;
                $style_parts[] = "width: {$w_css}";
            }

            if ( ! empty( $h ) ) {
                $tags->set_attribute( 'height', $h );
                $h_css         = is_numeric( $h ) ? $h . 'px' : $h;
                $style_parts[] = "height: {$h_css}";
            }

            if ( ! empty( $style_parts ) ) {
                $existing_style = $tags->get_attribute( 'style' );
                $tags->set_attribute( 'style', edgeone_merge_style( $existing_style, $style_parts, ! empty( $w ), ! empty( $h ) ) );
            }
        }

        // --- 2. 处理鉴权 ---
        if ( ! empty( $block['attrs']['edgeoneAuth'] ) ) {
            $cfg = edgeone_get_settings();
            if ( ! empty( $cfg['secret'] ) ) {
                $is_static_context = is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
                $is_home_view      = function_exists( 'is_front_page' ) && ( is_front_page() || is_home() );
                $use_hybrid_server = ! $is_static_context && ( $cfg['mode'] === 'hybrid' || ( $cfg['home_server_sign'] === '1' && $is_home_view ) );

                if ( $is_static_context || $use_hybrid_server ) {
                    global $edgeone_has_hybrid_blocks;
                    $transformed = false;

                    $src = $tags->get_attribute( 'src' );
                    if ( $src && edgeone_should_sign_url( $src, $cfg['allowed_domains'] ) ) {
                        if ( $use_hybrid_server ) {
                            $tags->set_attribute( 'data-eo-src', $src );
                            $tags->set_attribute( 'data-eo-sig', edgeone_make_ticket( $src, $cfg['secret'] ) );
                            $transformed = true;
                        }
                        $tags->set_attribute( 'src', edgeone_sign_url( $src, $cfg['secret'], $cfg['param'], $cfg['allowed_domains'] ) );
                    }

                    $srcset = $tags->get_attribute( 'srcset' );
                    if ( $srcset ) {
                        if ( $use_hybrid_server ) {
                            $entries   = edgeone_parse_srcset_entries( $srcset );
                            $payload   = array();
                            $has_match = false;
                            foreach ( $entries as $entry ) {
                                $u = $entry['url'];
                                if ( edgeone_should_sign_url( $u, $cfg['allowed_domains'] ) ) {
                                    $has_match = true;
                                    $payload[] = array(
                                        'u' => $u,
                                        's' => edgeone_make_ticket( $u, $cfg['secret'] ),
                                        'd' => $entry['descriptor'],
                                    );
                                } else {
                                    $payload[] = array(
                                        'u' => $u,
                                        's' => '',
                                        'd' => $entry['descriptor'],
                                    );
                                }
                            }
                            if ( $has_match ) {
                                $tags->set_attribute( 'data-eo-srcset', wp_json_encode( $payload ) );
                                $transformed = true;
                            }
                        }
                        $tags->set_attribute( 'srcset', edgeone_sign_srcset_string( $srcset, $cfg ) );
                    }

                    if ( $tag_name === 'video' ) {
                        if ( $use_hybrid_server && $tags->get_attribute( 'preload' ) === null ) {
                            $tags->set_attribute( 'preload', 'metadata' );
                        }
                        $poster = $tags->get_attribute( 'poster' );
                        if ( $poster && edgeone_should_sign_url( $poster, $cfg['allowed_domains'] ) ) {
                            if ( $use_hybrid_server ) {
                                $tags->set_attribute( 'data-eo-poster', $poster );
                                $tags->set_attribute( 'data-eo-poster-sig', edgeone_make_ticket( $poster, $cfg['secret'] ) );
                                $transformed = true;
                            }
                            $tags->set_attribute( 'poster', edgeone_sign_url( $poster, $cfg['secret'], $cfg['param'], $cfg['allowed_domains'] ) );
                        }
                        while ( $tags->next_tag( array( 'tag_name' => 'source' ) ) ) {
                            $source_src = $tags->get_attribute( 'src' );
                            if ( $source_src && edgeone_should_sign_url( $source_src, $cfg['allowed_domains'] ) ) {
                                if ( $use_hybrid_server ) {
                                    $tags->set_attribute( 'data-eo-src', $source_src );
                                    $tags->set_attribute( 'data-eo-sig', edgeone_make_ticket( $source_src, $cfg['secret'] ) );
                                    $transformed = true;
                                }
                                $tags->set_attribute( 'src', edgeone_sign_url( $source_src, $cfg['secret'], $cfg['param'], $cfg['allowed_domains'] ) );
                            }
                        }
                    }

                    if ( $transformed ) {
                        $edgeone_has_hybrid_blocks = true;
                    }
                } else {
                    global $edgeone_has_auth_blocks;
                    $transformed = false;

                    $src = $tags->get_attribute( 'src' );
                    if ( $src && edgeone_should_sign_url( $src, $cfg['allowed_domains'] ) ) {
                        $tags->set_attribute( 'data-eo-src', $src );
                        $tags->set_attribute( 'data-eo-sig', edgeone_make_ticket( $src, $cfg['secret'] ) );
                        $tags->remove_attribute( 'src' );
                        $transformed = true;
                    }

                    $srcset = $tags->get_attribute( 'srcset' );
                    if ( $srcset ) {
                        $entries   = edgeone_parse_srcset_entries( $srcset );
                        $payload   = array();
                        $has_match = false;
                        foreach ( $entries as $entry ) {
                            $u = $entry['url'];
                            if ( edgeone_should_sign_url( $u, $cfg['allowed_domains'] ) ) {
                                $has_match = true;
                                $payload[] = array(
                                    'u' => $u,
                                    's' => edgeone_make_ticket( $u, $cfg['secret'] ),
                                    'd' => $entry['descriptor'],
                                );
                            } else {
                                $payload[] = array(
                                    'u' => $u,
                                    's' => '',
                                    'd' => $entry['descriptor'],
                                );
                            }
                        }
                        if ( $has_match ) {
                            $tags->set_attribute( 'data-eo-srcset', wp_json_encode( $payload ) );
                            $tags->remove_attribute( 'srcset' );
                            $transformed = true;
                        }
                    }

                    if ( $tag_name === 'video' ) {
                        if ( $tags->get_attribute( 'preload' ) === null ) {
                            $tags->set_attribute( 'preload', 'metadata' );
                        }
                        $poster = $tags->get_attribute( 'poster' );
                        if ( $poster && edgeone_should_sign_url( $poster, $cfg['allowed_domains'] ) ) {
                            $tags->set_attribute( 'data-eo-poster', $poster );
                            $tags->set_attribute( 'data-eo-poster-sig', edgeone_make_ticket( $poster, $cfg['secret'] ) );
                            $tags->remove_attribute( 'poster' );
                            $transformed = true;
                        }
                        while ( $tags->next_tag( array( 'tag_name' => 'source' ) ) ) {
                            $source_src = $tags->get_attribute( 'src' );
                            if ( $source_src && edgeone_should_sign_url( $source_src, $cfg['allowed_domains'] ) ) {
                                $tags->set_attribute( 'data-eo-src', $source_src );
                                $tags->set_attribute( 'data-eo-sig', edgeone_make_ticket( $source_src, $cfg['secret'] ) );
                                $tags->remove_attribute( 'src' );
                                $transformed = true;
                            }
                        }
                    }

                    if ( $transformed ) {
                        $edgeone_has_auth_blocks = true;
                    }
                }
            }
        }

        return $tags->get_updated_html();
    }

    return $content;
}
add_filter( 'render_block', 'edgeone_render_filter', 10, 2 );

// =================================================================
// 4. 批量实时签发接口 & 前端按需加载脚本 (兼容 WP Super Cache 等页面缓存)
// =================================================================

add_action( 'wp_ajax_edgeone_sign_urls', 'edgeone_ajax_sign_urls' );
add_action( 'wp_ajax_nopriv_edgeone_sign_urls', 'edgeone_ajax_sign_urls' );
function edgeone_ajax_sign_urls() {
    nocache_headers();
    if ( ! headers_sent() ) {
        header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
    }

    $items_raw = isset( $_POST['items'] ) ? wp_unslash( (string) $_POST['items'] ) : '';
    if ( $items_raw === '' ) {
        wp_send_json_error( array( 'message' => 'Missing items' ), 400 );
    }

    $items = json_decode( $items_raw, true );
    if ( ! is_array( $items ) ) {
        wp_send_json_error( array( 'message' => 'Invalid items' ), 400 );
    }

    $cfg = edgeone_get_settings();
    if ( empty( $cfg['secret'] ) ) {
        wp_send_json_error( array( 'message' => 'Secret key not configured' ), 400 );
    }

    $result_map = array();
    $count      = 0;
    foreach ( $items as $item ) {
        if ( $count >= 100 ) {
            break;
        }
        if ( ! is_array( $item ) || empty( $item['u'] ) || empty( $item['s'] ) ) {
            continue;
        }
        $raw_url = (string) $item['u'];
        $sig     = (string) $item['s'];
        if ( isset( $result_map[ $raw_url ] ) ) {
            continue;
        }
        if ( ! edgeone_verify_ticket( $raw_url, $sig, $cfg['secret'] ) ) {
            continue;
        }
        $result_map[ $raw_url ] = edgeone_sign_url( $raw_url, $cfg['secret'], $cfg['param'], $cfg['allowed_domains'] );
        $count++;
    }

    wp_send_json_success( array(
        'map'         => $result_map,
        'ttl'         => $cfg['ttl'],
        'server_time' => time(),
    ) );
}

add_action( 'wp_footer', 'edgeone_enqueue_frontend_assets', 19 );
function edgeone_enqueue_frontend_assets() {
    global $edgeone_has_auth_blocks, $edgeone_has_hybrid_blocks;
    if ( empty( $edgeone_has_auth_blocks ) && empty( $edgeone_has_hybrid_blocks ) ) {
        return;
    }

    $cfg        = edgeone_get_settings();
    $script_url = add_query_arg( 'ver', EDGEONE_AUTH_VERSION, plugins_url( 'frontend.js', __FILE__ ) );

    if ( ! empty( $edgeone_has_auth_blocks ) ) {
        wp_enqueue_script(
            'edgeone-frontend',
            plugins_url( 'frontend.js', __FILE__ ),
            array(),
            EDGEONE_AUTH_VERSION,
            true
        );
        wp_localize_script(
            'edgeone-frontend',
            'edgeoneAuthConfig',
            array(
                'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                'ttl'          => $cfg['ttl'],
                'forceInitial' => false,
            )
        );
        return;
    }

    $hybrid_cfg = array(
        'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
        'ttl'       => $cfg['ttl'],
        'genAt'     => time(),
        'scriptUrl' => $script_url,
    );
    ?>
<script data-no-instant>
(function(){var c=<?php echo wp_json_encode( $hybrid_cfg ); ?>;var loaded=false;function heal(f){if(loaded){if(window.edgeoneAuthRefresh)window.edgeoneAuthRefresh(!!f);return;}loaded=true;window.edgeoneAuthConfig={ajaxUrl:c.ajaxUrl,ttl:c.ttl,forceInitial:!!f};var s=document.createElement('script');s.src=c.scriptUrl;s.async=true;document.head.appendChild(s);}function check(){var n=Math.floor(Date.now()/1000),safe=c.ttl>60?(c.ttl-60):Math.max(10,Math.floor(c.ttl/2));if((n-c.genAt)>=safe){heal(true);return;}var imgs=document.querySelectorAll('img[data-eo-src],img[data-eo-srcset]');for(var i=0;i<imgs.length;i++){var img=imgs[i];if(img.complete&&img.naturalWidth===0&&img.getAttribute('src')){heal(true);return;}if(!img._eoWatch){img._eoWatch=true;img.addEventListener('error',function(){heal(true);},{once:true});}}var vids=document.querySelectorAll('video');for(var j=0;j<vids.length;j++){var v=vids[j];if(!v.getAttribute('data-eo-src')&&!v.getAttribute('data-eo-poster')&&!v.querySelector('source[data-eo-src]'))continue;if(!v._eoWatch){v._eoWatch=true;v.addEventListener('error',function(){this._eoFailed=true;heal(true);},{once:true});v.addEventListener('play',function(){if((Math.floor(Date.now()/1000)-c.genAt)>=safe){this._eoAutoResume=true;if(typeof this.pause==='function')this.pause();heal(true);}},false);}}}check();document.addEventListener('pjax:complete',check,false);document.addEventListener('instantclick:change',check,false);})();
</script>
    <?php
}

add_filter( 'script_loader_tag', 'edgeone_defer_frontend_script', 10, 3 );
function edgeone_defer_frontend_script( $tag, $handle, $src ) {
    if ( $handle === 'edgeone-frontend' && ! is_admin() ) {
        if ( strpos( $tag, ' defer' ) === false && strpos( $tag, ' async' ) === false ) {
            $tag = str_replace( ' src=', ' defer data-no-instant src=', $tag );
        }
    }
    return $tag;
}
