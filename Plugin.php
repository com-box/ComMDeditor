<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * ComBox 主题配套插件：在后台 Markdown 编辑器工具栏追加短代码快捷按钮。
 *
 * @package ComMDeditor
 * @author aijun
 * @version 1.1.0
 * @since 1.0.0
 * @link https://aijun.org
 */

use Typecho\Plugin as PluginCore;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Checkbox;
use Typecho\Widget\Helper\Form\Element\Radio;

class ComMDeditor_Plugin implements PluginInterface
{
    /** 插件目录名（用于读取配置与拼接资源路径） */
    const NAME = 'ComMDeditor';

    /** 允许的按钮样式白名单 */
    const STYLES = array('default', 'rounded', 'pill');

    /**
     * 激活插件
     *
     * @access public
     * @return string
     * @throws \Typecho\Plugin\Exception
     */
    public static function activate()
    {
        // 后台编辑器 JS（write-post.php / write-page.php 引入 editor-js.php）
        PluginCore::factory('admin/editor-js.php')->markdownEditor = array(__CLASS__, 'renderButtons');

        // 后台头部 CSS（admin/header.php 以 filter 方式调用）
        // 注意：回调方法名必须与首次激活时一致，否则已激活状态下会找不到方法（handles 存于数据库）
        PluginCore::factory('admin/header.php')->header = array(__CLASS__, 'header');

        return _t('插件已启用：文章/页面编辑页的编辑器工具栏已追加短代码按钮。');
    }

    /**
     * 禁用插件
     *
     * @access public
     * @return string
     * @throws \Typecho\Plugin\Exception
     */
    public static function deactivate()
    {
        return _t('插件已禁用。');
    }

    /**
     * 插件配置面板
     *
     * @access public
     * @param Form $form
     * @return void
     */
    public static function config(Form $form)
    {
        $buttonStyle = new Radio(
            'buttonStyle',
            array(
                'default' => _t('默认样式'),
                'rounded' => _t('圆角按钮'),
                'pill'    => _t('胶囊按钮')
            ),
            'default',
            _t('按钮样式'),
            _t('选择快捷按钮的显示样式')
        );
        $form->addInput($buttonStyle);

        $showTooltips = new Checkbox(
            'showTooltips',
            array('show' => _t('显示工具提示')),
            array('show'),
            _t('工具提示'),
            _t('鼠标悬停时显示按钮说明')
        );
        $form->addInput($showTooltips);
    }

    /**
     * 个人用户配置面板
     *
     * @access public
     * @param Form $form
     * @return void
     */
    public static function personalConfig(Form $form)
    {
    }

    /**
     * 读取插件配置项
     *
     * @access private
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    private static function getOption($key, $default = null)
    {
        static $config = null;

        if (null === $config) {
            $config = \Helper::options()->plugin(self::NAME);
        }

        if (!is_object($config)) {
            return $default;
        }

        $value = $config->{$key};

        return (null === $value || '' === $value) ? $default : $value;
    }

    /**
     * 后台头部注入样式表
     *
     * 方法名固定为 header，与 activate() 中注册的回调保持一致；
     * renderHeader() 仅作为别名，避免历史激活记录指向不同方法名时报错。
     *
     * @access public
     * @param string $header
     * @return string
     */
    public static function header($header = '')
    {
        return self::renderHeader($header);
    }

    /**
     * renderHeader 实现（供 header() 转发）
     *
     * @access public
     * @param string $header
     * @return string
     */
    public static function renderHeader($header = '')
    {
        $href = self::buildCssUrl();

        $tag = '<link rel="stylesheet" type="text/css" href="'
            . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" />';

        return (string) $header . $tag;
    }

    /**
     * 生成样式表 URL（带文件时间戳版本号，避免缓存）
     *
     * @access private
     * @return string
     */
    private static function buildCssUrl()
    {
        $baseUrl = rtrim((string) \Helper::options()->pluginUrl, '/');
        $cssFile = __DIR__ . '/assets/style.css';
        $version = file_exists($cssFile) ? (int) filemtime($cssFile) : 0;

        $href = $baseUrl . '/' . self::NAME . '/assets/style.css';
        if ($version > 0) {
            $href .= '?v=' . $version;
        }

        return $href;
    }

    /**
     * 渲染短代码快捷按钮（输出一段立即执行的 JS，由 editor-js.php 内联调用）
     *
     * @access public
     * @param mixed $content 编辑器传入的文章内容
     * @return void
     */
    public static function renderButtons($content = null)
    {
        $style = self::getOption('buttonStyle', 'default');
        if (!in_array($style, self::STYLES, true)) {
            $style = 'default';
        }

        $tooltips = self::getOption('showTooltips', array('show'));
        if (is_array($tooltips)) {
            $tooltips = in_array('show', $tooltips, true);
        } else {
            $tooltips = ('show' === (string) $tooltips);
        }

        // JSON_HEX_* 保证注入 JS 上下文时不会逃逸出 script 标签
        $configJson = json_encode(
            array(
                'style'    => $style,
                'tooltips' => $tooltips ? true : false,
                // 兜底：若 admin/header.php 的 hook 未生效，编辑页 JS 会自行补挂样式表
                'cssUrl'   => self::buildCssUrl()
            ),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        if (false === $configJson) {
            $configJson = '{"style":"default","tooltips":true}';
        }

        ?>
(function () {
    'use strict';

    if (!window.jQuery) {
        return;
    }

    var $ = window.jQuery;
    var CONFIG = <?php echo $configJson; ?>;
    var ROW_ID = 'wmd-shortcode-row';
    var PLACEHOLDER = '文本';

    /* 兜底：admin/header.php 的 hook 若未生效，这里自行补挂样式表 */
    (function () {
        if (!CONFIG.cssUrl) {
            return;
        }
        var links = document.getElementsByTagName('link');
        for (var i = 0; i < links.length; i++) {
            if (links[i].getAttribute('href') && links[i].getAttribute('href').indexOf('ComMDeditor/assets/style.css') !== -1) {
                return;
            }
        }
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.type = 'text/css';
        link.href = CONFIG.cssUrl;
        document.getElementsByTagName('head')[0].appendChild(link);
    })();

    var NOTE_TYPES = ['note', 'tip', 'warning', 'important', 'caution', 'danger'];
    var BUTTON_TYPES = ['light', 'blue', 'green', 'grey', 'red', 'yellow', 'dark'];

    /* 属性中出现这些字符会破坏主题的短代码正则，必须剔除 */
    var UNSAFE_ATTR = /["'\[\]<>]/;

    var BUTTONS = [
        {
            id: 'wmd-shortcode-note',
            className: 'wmd-button wmd-shortcode-button shortcode-note',
            title: '提示框 Note',
            text: '提示框',
            dialog: true,
            dialogTitle: '插入提示框',
            fields: [
                {
                    name: 'type', label: '类型', type: 'select', default: 'note', options: [
                        { value: 'note', text: 'Note-普通提示信息' },
                        { value: 'tip', text: 'Tip-使用技巧' },
                        { value: 'warning', text: 'Warning-注意事项' },
                        { value: 'important', text: 'Important-重要内容' },
                        { value: 'caution', text: 'Caution-小心操作' },
                        { value: 'danger', text: 'Danger-危险操作警告' }
                    ]
                },
                { name: 'title', label: '标题(可选)', type: 'text', placeholder: '自定义标题' },
                { name: 'content', label: '内容', type: 'textarea', placeholder: '提示内容' }
            ]
        },
        {
            id: 'wmd-shortcode-highlight',
            className: 'wmd-button wmd-shortcode-button shortcode-highlight',
            title: '文本高亮 ==Text==',
            text: '高亮',
            action: 'wrap',
            before: '==',
            after: '=='
        },
        {
            id: 'wmd-shortcode-kbd',
            className: 'wmd-button wmd-shortcode-button shortcode-kbd',
            title: '键盘按键 [kbd]',
            text: '键帽',
            action: 'wrap',
            before: '[kbd]',
            after: '[/kbd]'
        },
        {
            id: 'wmd-shortcode-button',
            className: 'wmd-button wmd-shortcode-button shortcode-button',
            title: '按钮 Buttons',
            text: '按钮',
            dialog: true,
            dialogTitle: '插入按钮',
            fields: [
                { name: 'url', label: '链接地址', type: 'text', placeholder: 'https://example.com', required: true },
                {
                    name: 'type', label: '样式', type: 'select', default: 'blue', options: [
                        { value: 'light', text: '线框 Light' },
                        { value: 'blue', text: '蓝色 Blue' },
                        { value: 'green', text: '绿色 Green' },
                        { value: 'grey', text: '灰色 Grey' },
                        { value: 'red', text: '红色 Red' },
                        { value: 'yellow', text: '黄色 Yellow' },
                        { value: 'dark', text: '深色 Dark' }
                    ]
                },
                { name: 'text', label: '按钮文字', type: 'text', placeholder: '按钮文字', required: true }
            ]
        },
        {
            id: 'wmd-shortcode-gallery',
            className: 'wmd-button wmd-shortcode-button shortcode-gallery',
            title: '相册 Gallery',
            text: '相册',
            dialog: true,
            dialogTitle: '插入相册',
            fields: [
                {
                    name: 'mode', label: '模式', type: 'select', default: 'images', options: [
                        { value: 'images', text: '标签内图片' },
                        { value: 'all', text: '文章所有附件' },
                        { value: 'ids', text: '指定附件 ID' }
                    ]
                },
                {
                    name: 'ids', label: '附件ID(逗号分隔)', type: 'text', placeholder: '128,129,130',
                    visibleWhen: { field: 'mode', value: 'ids' },
                    requiredWhen: { field: 'mode', value: 'ids' }
                },
                { name: 'columns', label: '列数', type: 'number', default: '3', min: 1, max: 6, step: 1 }
            ]
        },
        {
            id: 'wmd-shortcode-collapse',
            className: 'wmd-button wmd-shortcode-button shortcode-collapse',
            title: '折叠 Collapse',
            text: '折叠',
            dialog: true,
            dialogTitle: '插入折叠面板',
            fields: [
                { name: 'title', label: '标题', type: 'text', placeholder: '点击展开', default: '点击展开' },
                { name: 'open', label: '默认展开', type: 'checkbox', default: false },
                { name: 'content', label: '内容', type: 'textarea', placeholder: '折叠内容' }
            ]
        },
        {
            id: 'wmd-shortcode-download',
            className: 'wmd-button wmd-shortcode-button shortcode-download',
            title: '下载 Download',
            text: '下载',
            dialog: true,
            dialogTitle: '插入下载按钮',
            fields: [
                { name: 'url', label: '下载地址', type: 'text', placeholder: 'https://example.com/file.zip', required: true },
                { name: 'size', label: '文件大小(可选)', type: 'text', placeholder: '12.5 MB' },
                { name: 'text', label: '按钮文字', type: 'text', placeholder: '下载文件', required: true }
            ]
        },
        {
            id: 'wmd-shortcode-figure',
            className: 'wmd-button wmd-shortcode-button shortcode-figure',
            title: '照片展示 Figure',
            text: '照片',
            dialog: true,
            dialogTitle: '插入照片信息',
            fields: [
                { name: 'src', label: '图片地址', type: 'text', placeholder: 'https://example.com/image.jpg', required: true },
                { name: 'alt', label: 'ALT文字', type: 'text', placeholder: '图片描述' },
                { name: 'caption', label: '说明文字', type: 'textarea', placeholder: '图片说明（支持 MarkDown 格式）' }
            ]
        },
        {
            id: 'wmd-shortcode-footnote',
            className: 'wmd-button wmd-shortcode-button shortcode-footnote',
            title: '注脚',
            text: '注脚',
            dialog: true,
            dialogTitle: '插入注脚',
            fields: [
                { name: 'number', label: '注脚编号', type: 'text', placeholder: '阿拉伯数字，如 1', required: true },
                { name: 'content', label: '注脚内容', type: 'textarea', placeholder: '注脚内容', required: true }
            ]
        }
    ];

    /* ============================================================
     * 基础工具
     * ============================================================ */

    var savedRange = null;

    function getTextarea() {
        var ta = document.getElementById('text');
        if (!ta) {
            ta = document.querySelector('textarea[name="text"]');
        }
        return ta;
    }

    /** 剔除会破坏短代码结构的字符 */
    function clean(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/["'\[\]<>]/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function attr(name, value) {
        return ' ' + name + '="' + clean(value) + '"';
    }

    function clampColumns(value) {
        var n = parseInt(value, 10);
        if (isNaN(n)) {
            n = 3;
        }
        return Math.min(6, Math.max(1, n));
    }

    function escapeRegExp(str) {
        return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    /** 字段是否处于可见（启用）状态 */
    function fieldVisible(field, data) {
        if (!field.visibleWhen) {
            return true;
        }
        return String(data[field.visibleWhen.field]) === String(field.visibleWhen.value);
    }

    /** 字段在当前上下文是否必填 */
    function fieldRequired(field, data) {
        if (field.requiredWhen) {
            return String(data[field.requiredWhen.field]) === String(field.requiredWhen.value);
        }
        return !!field.required;
    }

    /* ============================================================
     * 文本写入：优先 execCommand，保留浏览器撤销栈（Ctrl+Z）
     * ============================================================ */

    function saveRange() {
        var ta = getTextarea();
        if (!ta) {
            savedRange = null;
            return;
        }
        savedRange = { start: ta.selectionStart, end: ta.selectionEnd };
    }

    function getRange(ta) {
        if (savedRange && typeof savedRange.start === 'number' && typeof savedRange.end === 'number') {
            return savedRange;
        }
        return { start: ta.selectionStart, end: ta.selectionEnd };
    }

    function applyEdit(start, end, text, caretStart, caretEnd) {
        var ta = getTextarea();
        if (!ta) {
            return false;
        }

        var oldValue = ta.value;
        var length = oldValue.length;

        if (typeof start !== 'number' || isNaN(start) || start < 0) {
            start = 0;
        }
        if (typeof end !== 'number' || isNaN(end) || end < start) {
            end = start;
        }
        if (start > length) {
            start = length;
        }
        if (end > length) {
            end = length;
        }

        ta.focus();
        try {
            ta.setSelectionRange(start, end);
        } catch (e) {}

        var expected = length - (end - start) + text.length;
        var done = false;
        try {
            done = document.execCommand('insertText', false, text);
        } catch (e) {
            done = false;
        }
        // execCommand 不可用或未生效时降级为直接赋值
        if (!done || ta.value.length !== expected) {
            ta.value = oldValue.substring(0, start) + text + oldValue.substring(end);
        }

        ta.focus();
        try {
            ta.setSelectionRange(caretStart, caretEnd);
        } catch (e) {}

        savedRange = null;
        $(ta).trigger('input').trigger('change');
        return true;
    }

    /**
     * 在光标处插入文本
     * @param {string} text
     * @param {number} [caretOffset] 相对插入起点的光标偏移，缺省置于文本末尾
     */
    function insertText(text, caretOffset) {
        var ta = getTextarea();
        if (!ta) {
            return false;
        }
        var range = getRange(ta);
        var pos = range.start + (typeof caretOffset === 'number' ? caretOffset : text.length);
        return applyEdit(range.start, range.end, text, pos, pos);
    }

    /** 用 before / after 包裹选区，无选区时插入占位文字并选中 */
    function wrapSelection(before, after) {
        var ta = getTextarea();
        if (!ta) {
            return false;
        }
        var range = getRange(ta);
        var selected = ta.value.substring(range.start, range.end);
        var body = selected === '' ? PLACEHOLDER : selected;
        var text = before + body + after;
        var from = range.start + before.length;
        return applyEdit(range.start, range.end, text, from, from + body.length);
    }

    /** 注脚：光标处插入标记，文末追加定义 */
    function insertFootnote(id, content) {
        var ta = getTextarea();
        if (!ta) {
            return false;
        }

        var mark = '[^' + id + ']';
        var range = getRange(ta);
        var markEnd = range.start + mark.length;
        var bodyEmpty = ta.value.replace(/\s/g, '') === '';

        if (!insertText(mark, null)) {
            return false;
        }

        var current = getTextarea().value;
        // 文末已有的换行/空白先归一化，避免反复插入时累积空行
        var bodyEnd = current.replace(/[\n \t]+$/, '').length;
        var exists = /(?:^|\n)\s*\[\^[^\]]+\]:/.test(current);

        var prefix;
        if (exists) {
            prefix = '\n';                                    // 已有注脚：定义紧接上一行
        } else {
            prefix = bodyEmpty ? '\n\n' : '\n\n\n';           // 首次：正文后空两行，定义落在第 3 行
        }

        var desc = prefix + '  [^' + id + ']: ' + (content || '注脚内容');

        return applyEdit(bodyEnd, current.length, desc, markEnd, markEnd);
    }

    /* ============================================================
     * 表单校验
     * ============================================================ */

    function validate(btn, data) {
        var errors = [];

        for (var i = 0; i < btn.fields.length; i++) {
            var field = btn.fields[i];
            if (field.type === 'checkbox' || !fieldVisible(field, data)) {
                continue;
            }

            var raw = data[field.name] === undefined || data[field.name] === null ? '' : String(data[field.name]);
            var value = raw.trim();

            if (value === '') {
                if (fieldRequired(field, data)) {
                    errors.push({ name: field.name, message: '「' + field.label + '」不能为空' });
                }
                continue;
            }

            if (UNSAFE_ATTR.test(raw)) {
                errors.push({ name: field.name, message: '「' + field.label + '」不能包含引号、尖括号或方括号' });
                continue;
            }

            if (field.name === 'url' && !/^(https?:\/\/|mailto:|tel:|\/|\.{1,2}\/|#)/i.test(value)) {
                errors.push({ name: field.name, message: '「' + field.label + '」需以 http://、https:// 或 / 开头' });
                continue;
            }

            if (field.name === 'columns') {
                var num = parseInt(value, 10);
                if (isNaN(num) || String(num) !== value) {
                    errors.push({ name: field.name, message: '「' + field.label + '」必须是整数' });
                } else if (num < 1 || num > 6) {
                    errors.push({ name: field.name, message: '「' + field.label + '」需在 1-6 之间' });
                }
                continue;
            }

            if (field.name === 'ids' && !/^\d+(\s*,\s*\d+)*$/.test(value)) {
                errors.push({ name: field.name, message: '「' + field.label + '」需为逗号分隔的数字，如 128,129,130' });
                continue;
            }

            if (field.name === 'number' && !/^[A-Za-z0-9_-]+$/.test(value)) {
                errors.push({ name: field.name, message: '「' + field.label + '」只能使用字母、数字、下划线或短横线' });
            }
        }

        return errors;
    }

    /* ============================================================
     * 生成短代码
     * ============================================================ */

    function build(btn, data) {
        var id = btn.id;

        if (id === 'wmd-shortcode-note') {
            var type = NOTE_TYPES.indexOf(data.type) >= 0 ? data.type : 'note';
            var open = '[' + (data.title ? type + '|' + clean(data.title) : type) + ']';
            var body = String(data.content === undefined || data.content === null ? '' : data.content).trim();
            if (body === '') {
                return { text: open + '\n\n[/' + type + ']', caret: open.length + 1 };
            }
            return { text: open + body + '[/' + type + ']', caret: null };
        }

        if (id === 'wmd-shortcode-button') {
            var btnType = BUTTON_TYPES.indexOf(data.type) >= 0 ? data.type : 'blue';
            return {
                text: '[button url="' + clean(data.url) + '" type="' + btnType + '"]'
                    + String(data.text).trim() + '[/button]',
                caret: null
            };
        }

        if (id === 'wmd-shortcode-gallery') {
            var columns = clampColumns(data.columns);
            if (data.mode === 'all') {
                return { text: '[gallery ids="all" columns="' + columns + '"]', caret: null };
            }
            if (data.mode === 'ids') {
                return {
                    text: '[gallery ids="' + clean(data.ids).replace(/\s+/g, '') + '" columns="' + columns + '"]',
                    caret: null
                };
            }
            return {
                text: '[gallery columns="' + columns + '"]\n'
                    + '![图片1](/pic/01.jpg)\n'
                    + '![图片2](/pic/02.jpg)\n'
                    + '[/gallery]',
                caret: null
            };
        }

        if (id === 'wmd-shortcode-collapse') {
            var title = String(data.title === undefined ? '' : data.title).trim() || '点击展开';
            var open2 = '[collapse' + attr('title', title) + ']';
            if (data.open) {
                open2 = open2.replace(/\]$/, ' open="1"]');
            }
            var inner = String(data.content === undefined || data.content === null ? '' : data.content).trim();
            if (inner === '') {
                return { text: open2 + '\n\n[/collapse]', caret: open2.length + 1 };
            }
            return { text: open2 + '\n' + inner + '\n[/collapse]', caret: null };
        }

        if (id === 'wmd-shortcode-download') {
            var open3 = '[download url="' + clean(data.url) + '"';
            if (data.size) {
                open3 += attr('size', data.size);
            }
            open3 += ']';
            return {
                text: open3 + String(data.text === undefined ? '下载文件' : data.text).trim() + '[/download]',
                caret: null
            };
        }

        if (id === 'wmd-shortcode-figure') {
            var open4 = '[figure' + attr('src', data.src);
            if (data.alt) {
                open4 += attr('alt', data.alt);
            }
            open4 += ']';
            var cap = String(data.caption === undefined || data.caption === null ? '' : data.caption).trim();
            if (cap === '') {
                return { text: open4 + '\n\n[/figure]', caret: open4.length + 1 };
            }
            return { text: open4 + '\n' + cap + '\n[/figure]', caret: null };
        }

        return null;
    }

    /* ============================================================
     * 对话框
     * ============================================================ */

    function closeDialog() {
        $('.wmd-shortcode-dialog-overlay').remove();
        $(document).off('keydown.commdeditor');
    }

    function openDialog(btn) {
        closeDialog();

        var overlay = $('<div class="wmd-shortcode-dialog-overlay"></div>').appendTo(document.body);
        var dialog = $('<div class="wmd-shortcode-dialog"></div>').appendTo(overlay);

        var header = $('<div class="wmd-shortcode-dialog-header"></div>').appendTo(dialog);
        $('<h3></h3>').text(btn.dialogTitle || '插入短代码').appendTo(header);
        $('<button type="button" class="wmd-shortcode-dialog-close">&times;</button>')
            .attr('aria-label', '关闭')
            .appendTo(header)
            .on('click', closeDialog);

        var body = $('<div class="wmd-shortcode-dialog-body"></div>').appendTo(dialog);
        var alertBox = $('<div class="wmd-shortcode-dialog-alert"></div>').hide().appendTo(body);

        /* --- 表单字段 --- */
        btn.fields.forEach(function (field) {
            var wrap = $('<div class="wmd-shortcode-field"></div>')
                .attr('data-field', field.name)
                .appendTo(body);
            var inputId = 'sc-field-' + field.name;

            if (field.type === 'checkbox') {
                var checkbox = $('<input type="checkbox">').attr({ name: field.name, id: inputId });
                if (field.default) {
                    checkbox.prop('checked', true);
                }
                $('<label class="checkbox-label"></label>')
                    .attr('for', inputId)
                    .append(checkbox)
                    .append($('<span></span>').text(field.label))
                    .appendTo(wrap);
                return;
            }

            var label = $('<label></label>').attr('for', inputId).text(field.label).appendTo(wrap);
            if (field.required || field.requiredWhen) {
                label.append($('<span class="req"> *</span>'));
            }

            var input;
            if (field.type === 'select') {
                input = $('<select></select>').attr({ name: field.name, id: inputId });
                (field.options || []).forEach(function (opt) {
                    var value = (typeof opt === 'object') ? opt.value : opt;
                    var text = (typeof opt === 'object') ? opt.text : opt;
                    var option = $('<option></option>').attr('value', value).text(text);
                    if (String(value) === String(field.default)) {
                        option.prop('selected', true);
                    }
                    input.append(option);
                });
            } else if (field.type === 'textarea') {
                input = $('<textarea></textarea>').attr({
                    name: field.name,
                    id: inputId,
                    rows: 3,
                    placeholder: field.placeholder || ''
                });
                if (field.default !== undefined && field.default !== null && field.default !== '') {
                    input.val(field.default);
                }
            } else {
                var attrs = {
                    type: field.type || 'text',
                    name: field.name,
                    id: inputId,
                    placeholder: field.placeholder || ''
                };
                if (field.type === 'number') {
                    attrs.min = field.min === undefined ? 1 : field.min;
                    attrs.max = field.max === undefined ? 6 : field.max;
                    attrs.step = field.step === undefined ? 1 : field.step;
                }
                input = $('<input>').attr(attrs);
                if (field.default !== undefined && field.default !== null && field.default !== '') {
                    input.val(field.default);
                }
            }

            input.appendTo(wrap);
        });

        var footer = $('<div class="wmd-shortcode-dialog-footer"></div>').appendTo(dialog);
        $('<button type="button" class="btn btn-cancel">取消</button>').appendTo(footer).on('click', closeDialog);
        $('<button type="button" class="btn btn-primary btn-insert">插入</button>').appendTo(footer).on('click', submit);

        /* --- 行为 --- */
        function collect() {
            var data = {};
            dialog.find('[name]').each(function () {
                var el = $(this);
                var name = el.attr('name');
                if (!name) {
                    return;
                }
                data[name] = el.is(':checkbox') ? el.prop('checked') : el.val();
            });
            return data;
        }

        function refreshVisibility() {
            var data = collect();
            btn.fields.forEach(function (field) {
                if (!field.visibleWhen) {
                    return;
                }
                var wrap = dialog.find('[data-field="' + field.name + '"]');
                var show = String(data[field.visibleWhen.field]) === String(field.visibleWhen.value);
                wrap.toggle(show);
                wrap.find('input, select, textarea').prop('disabled', !show);
            });
        }

        function clearErrors() {
            dialog.find('.wmd-shortcode-field').removeClass('has-error');
            alertBox.hide().empty();
        }

        function showAlert(message) {
            alertBox.text(message).show();
        }

        function submit() {
            var data = collect();
            clearErrors();

            var errors = validate(btn, data);
            for (var i = 0; i < errors.length; i++) {
                dialog.find('[data-field="' + errors[i].name + '"]').addClass('has-error');
            }
            if (errors.length) {
                showAlert(errors[0].message);
                return;
            }

            if (btn.id === 'wmd-shortcode-footnote') {
                var id = String(data.number).trim();
                var ta = getTextarea();
                if (ta) {
                    var dup = new RegExp('\\[\\^' + escapeRegExp(id) + '\\]:');
                    if (dup.test(ta.value)) {
                        dialog.find('[data-field="number"]').addClass('has-error');
                        showAlert('注脚编号 [^' + id + '] 在文中已存在，请换一个编号。');
                        return;
                    }
                }
                if (!insertFootnote(id, String(data.content).trim())) {
                    showAlert('未找到编辑器输入框，无法插入注脚。');
                    return;
                }
                closeDialog();
                return;
            }

            var result = build(btn, data);
            if (!result) {
                showAlert('该按钮暂未实现插入逻辑。');
                return;
            }

            insertText(result.text, result.caret === null ? undefined : result.caret);
            closeDialog();
        }

        dialog.on('change', 'select', refreshVisibility);
        dialog.on('keydown', 'input, select', function (e) {
            if (e.keyCode === 13) {
                e.preventDefault();
                submit();
            }
        });
        $(document).on('keydown.commdeditor', function (e) {
            if (e.keyCode === 27) {
                closeDialog();
            }
        });

        refreshVisibility();

        dialog.find('input:visible:not(:checkbox), select:visible, textarea:visible').first().focus();
    }

    /* ============================================================
     * 按钮栏注入（幂等 + 轮询等待编辑器就绪）
     * ============================================================ */

    function buildRow() {
        var bar = document.getElementById('wmd-button-bar');
        if (!bar || !getTextarea()) {
            return false;
        }

        var $bar = $(bar);
        $bar.find('#' + ROW_ID).remove();

        var row = $('<div></div>')
            .attr('id', ROW_ID)
            .addClass('wmd-button-row wmd-shortcode-row')
            .addClass('wmd-shortcode-' + (CONFIG.style || 'default'))
            .appendTo($bar);

        BUTTONS.forEach(function (btn) {
            var $btn = $('<button type="button"></button>')
                .attr('id', btn.id)
                .addClass(btn.className)
                .text(btn.text);

            if (CONFIG.tooltips) {
                $btn.attr('data-tip', btn.title);
            }

            $btn.appendTo(row).on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                saveRange();
                if (btn.dialog) {
                    openDialog(btn);
                } else if (btn.action === 'wrap') {
                    wrapSelection(btn.before, btn.after);
                }
            });
        });

        return true;
    }

    var tries = 0;
    var timer = setInterval(function () {
        if (buildRow()) {
            clearInterval(timer);
            return;
        }
        tries += 1;
        if (tries > 60) { /* 最多等 6 秒 */
            clearInterval(timer);
        }
    }, 100);
})();
        <?php
    }
}
