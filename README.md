# EdgeOne Gutenberg Authentication (v1.6)

一个轻量级的 WordPress 插件，专门为古腾堡编辑器（Gutenberg Editor）设计。它能够为核心的**图片（Image）**和**视频（Video）**区块添加腾讯云 EdgeOne 的鉴权功能（方式 A），并提供强力的尺寸控制功能，解决主题 CSS 覆盖导致视频/图片尺寸设置无效的问题。

## ✨ 主要功能

*   **EdgeOne 鉴权集成（方式 A）**：
    *   无需手动计算签名，自动生成符合 EdgeOne 标准的鉴权 URL。
    *   URL 格式：`http://Domain/Path?token=timestamp-rand-uid-md5hash`（参数名与有效时长可在后台配置）。
    *   **兼容页面缓存插件**：前台静态 HTML 不写入会过期的 `token`，改为注入无状态 HMAC-SHA256 凭据，由前端脚本按需批量向服务端请求实时签名，兼容 WP Super Cache、WP Rocket、LiteSpeed Cache 等整页静态缓存。
    *   **性能优化与防过期**：无鉴权区块的页面不加载前端脚本；首屏资源单次批量请求签发；带 `loading="lazy"` 的图片通过 `IntersectionObserver` 在临近视口时按需签发；视频支持播放前过期自动续签与加载失败自动重签。
    *   **路径编码修复**：规范处理 URL 路径中的中文、空格与特殊字符（避免二次编码），并兼容端口号、相对路径、`srcset` 与视频 `poster` / `<source>`。

*   **强制尺寸控制（Universal Sizing）**：
    *   同时支持 **图片** 和 **视频** 区块。
    *   **强力覆盖**：除了设置 HTML `width/height` 属性外，插件会自动注入内联 CSS (`style="width: ...; height: ..."`)。
    *   **解决痛点**：有效解决大部分 WordPress 主题使用全局 CSS（如 `width: 100%`）导致无法自定义视频/图片大小的问题。
    *   **智能单位**：输入 `500` 自动识别为 `500px`，输入 `100%` 或 `auto` 保持不变。

*   **无构建工具要求**：
    *   无需 Node.js 编译或打包步骤，直接放入插件目录即可使用。
    *   采用平铺单层目录结构（`edgeone-auth.php`、`signing.php`、`editor.js`、`frontend.js`）。

## 🛠️ 环境要求

*   **WordPress 版本**：6.2 或更高（必须支持 `WP_HTML_Tag_Processor` 类）。
*   **PHP 版本**：7.4 或更高。

## 🚀 安装与配置

### 1. 安装插件
1.  下载本仓库代码。
2.  将 `edgeone-auth` 目录内的全部文件（`edgeone-auth.php`、`signing.php`、`editor.js`、`frontend.js`）放入 WordPress 的 `wp-content/plugins/edgeone-auth/` 目录中（或者直接将 `edgeone-auth` 文件夹打包为 zip 上传）。
3.  在 WordPress 后台 **插件** 页面启用 "EdgeOne Gutenberg Authentication (Universal)"。

### 2. 配置密钥与鉴权参数
1.  进入 WordPress 后台 **设置 (Settings)** -> **EdgeOne 鉴权**。
2.  在 **鉴权密钥 (Secret Key)** 栏中，填入你在腾讯云 EdgeOne 控制台获取的主密钥。
3.  （可选）按需调整 **鉴权参数名称**（默认 `token`）、**有效时长 (秒)**（默认 `900`）以及 **鉴权域名白名单**（留空则对开启了鉴权开关的区块全部签名）。
4.  点击保存更改；若使用了 WP Super Cache 等页面缓存插件，升级后清理一次旧缓存即可。

### 3. CDN 侧配置（重要！）
为了防止鉴权参数破坏 CDN 缓存，请务必在 **腾讯云 EdgeOne 控制台** 进行以下设置：
*   **缓存配置** -> **忽略查询字符串**：选择 **“忽略全部查询字符串”**。
*   或者选择 **“忽略指定查询字符串”**，并将 `token` 加入忽略列表。

> **注意**：如果不配置忽略查询字符串，每次签名生成的 URL 都不一样，会导致 CDN 无法命中缓存，直接回源，增加服务器压力。

## 📖 使用指南

1.  在古腾堡编辑器中，添加或选中一个 **图片 (Image)** 或 **视频 (Video)** 区块。
2.  查看右侧侧边栏，找到 **"EdgeOne & 尺寸设置"** 面板。
3.  **开启鉴权**：
    *   打开 "启用 EdgeOne 鉴权" 开关。
    *   前台访问时，该资源的 URL 将自动附带鉴权 Token。
4.  **设置尺寸**：
    *   在 "宽度" 或 "高度" 输入框中填入数值。
    *   示例：`600` (自动转为 px)、`100%`、`auto`。
    *   保存文章后，前台将强制应用此尺寸。

## 📝 版本历史

### v1.6
*   **兼容页面缓存插件**：改用无状态 HMAC 凭据 + 前端批量 AJAX 实时签发，解决 WP Super Cache 等整页缓存导致 `token` 过期的问题。
*   **性能优化**：无鉴权区块不加载前台 JS；首屏资源合并为单次请求；懒加载图片进入视口附近再签发；视频支持播放前/错误自动续签并保留播放进度。
*   **签名与渲染增强**：修复路径中文/空格编码及端口/相对路径拼接；补充 `srcset`、视频 `poster` / `<source>` 支持；合并保留原有非宽高内联样式；新增鉴权参数名、有效时长与域名白名单设置。
*   **目录结构**：整理为无子目录的平铺结构（`edgeone-auth.php`、`signing.php`、`editor.js`、`frontend.js`）。

### v1.5 (Universal)
*   **通用化支持**：将尺寸控制功能从仅支持视频扩展到同时支持图片和视频。
*   **样式注入优化**：统一使用内联 `style` 属性强制覆盖主题默认 CSS。
*   **变量标准化**：将属性名称标准化为 `edgeoneWidth` 和 `edgeoneHeight`。

### v1.0 - v1.4
*   实现了基础的鉴权逻辑 (Method A)。
*   实现了视频区块的宽度控制。

## ⚠️ 免责声明

本插件非腾讯云官方出品，仅为个人开发工具。请在使用前自行测试兼容性。

## 📄 License

MIT License.
