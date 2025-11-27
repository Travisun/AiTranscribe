<?php
/**
 * 
 * 这是一个AI转写助手插件，可以将你的碎片化输入（比如语音输入转文字）梳理为逻辑清晰，符合博文发布要求的文字内容。
 * 
 * @package AI 转写助手
 * @author 崔书书
 * @version 1.0.0
 * @link https://cuishushu.com
 * 
 * AI Transcription Assistant - Send content to AI for transcription and rewriting
 *
 * Project: AI Transcribe
 * Author: CuiShuShu <contact@sacredshiptech.com>
 * Website: https://www.cuishushu.com
 * Copyright: Sacred Ship Technologies Inc. https://www.sacredshiptech.com
 * Filename: Plugin.php
 * Location: usr/plugins/AiTranscribe/
 * Description: Main plugin file for AI transcription functionality
 *
 */

namespace TypechoPlugin\AiTranscribe;

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Widget\Options;
use Utils\Helper;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class Plugin implements PluginInterface
{
    /**
     * Activate plugin
     */
    public static function activate()
    {
        // Register action route
        \Typecho\Plugin::factory('admin/editor-js.php')->markdownEditor = [__CLASS__, 'renderEditorButton'];
        Helper::addAction('ai-transcribe', 'TypechoPlugin\\AiTranscribe\\Action');
    }

    /**
     * Deactivate plugin
     */
    public static function deactivate()
    {
        Helper::removeAction('ai-transcribe');
    }

    /**
     * Plugin configuration panel
     */
    public static function config(Form $form)
    {
        $openaiUrl = new Text(
            'openaiUrl',
            null,
            'https://api.siliconflow.cn/v1/chat/completions',
            _t('API 地址'),
            _t('输入 OpenAI 兼容的 API 端点地址')
        );
        $form->addInput($openaiUrl);

        $accessKey = new Text(
            'accessKey',
            null,
            '',
            _t('API 密钥'),
            _t('输入您的 API 密钥。<a style="color: #667eea;text-decoration:underline;" href="https://cloud.siliconflow.cn/i/USDgicnv" target="_blank">点此注册硅基流动账户并获取 API KEY</a>')
        );
        $form->addInput($accessKey);

        $model = new Text(
            'model',
            null,
            'Pro/deepseek-ai/DeepSeek-V3.2-Exp',
            _t('模型名称'),
            _t('输入模型名称（如：deepseek-ai/DeepSeek-V3、Qwen/Qwen2.5-72B-Instruct）')
        );
        $form->addInput($model);

        $systemPrompt = new Textarea(
            'systemPrompt',
            null,
            '你是一个写作助手，帮助用户改写和优化文本内容, 将碎片化的输入内容整理为表达逻辑清晰，用词用句符合日常习惯的普通博客文本段落。请在保持原意的基础上改写给定的内容。不需要归纳总结性的段落标题和列表，就是普通的段落就像自己写的博文一样。请以 JSON 格式返回响应：{"result": "改写后的文本"}',
            _t('系统提示词'),
            _t('输入 AI 的系统提示词。AI 必须返回 JSON 格式：{"result": "文本"}')
        );
        $form->addInput($systemPrompt);
    }

    /**
     * Personal configuration panel
     */
    public static function personalConfig(Form $form)
    {
        // No personal config needed
    }

    /**
     * Render AI button in editor toolbar
     */
    public static function renderEditorButton($content)
    {
        $options = Options::alloc();
        $actionUrl = $options->index . '/action/ai-transcribe';
        $security = \Widget\Security::alloc();
        $token = $security->getToken($actionUrl);
        
        // Note: This hook is called inside a <script> tag in editor-js.php
        // So we output JS code directly without <script> tags
        ?>
    // AI Transcription Button
    editor.hooks.chain('onPreviewRefresh', function() {
        if (document.getElementById('wmd-ai-button')) return;
        
        var buttonRow = document.getElementById('wmd-button-row');
        if (!buttonRow) return;

        var aiButton = document.createElement('li');
        aiButton.className = 'wmd-button';
        aiButton.id = 'wmd-ai-button';
        aiButton.title = '<?php _e('AI 转写'); ?>';
        aiButton.innerHTML = '<img src="<?php echo $options->pluginUrl('AiTranscribe/statics/deepseek.png'); ?>" style="width:20px;height:20px;" alt="AI">';
        aiButton.style.cursor = 'pointer';

        var spacer = buttonRow.querySelector('.wmd-spacer3');
        if (spacer) {
            spacer.parentNode.insertBefore(aiButton, spacer);
        } else {
            buttonRow.appendChild(aiButton);
        }

        // Create loading overlay
        function createOverlay() {
            var overlay = document.createElement('div');
            overlay.id = 'ai-loading-overlay';
            overlay.style.cssText = 'position:absolute;top:0;left:0;right:0;bottom:0;background:rgba(255,255,255,0.9);display:flex;flex-direction:column;align-items:center;justify-content:center;z-index:9999;';
            overlay.innerHTML = '<svg width="48" height="48" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><style>.spinner{transform-origin:center;animation:rotate 1.5s linear infinite}@keyframes rotate{100%{transform:rotate(360deg)}}.dot{animation:pulse 1.5s ease-in-out infinite}@keyframes pulse{0%,100%{opacity:.2}50%{opacity:1}}</style><g class="spinner"><circle class="dot" cx="12" cy="3" r="2" fill="#667eea"/><circle class="dot" cx="18.5" cy="6.5" r="2" fill="#667eea" style="animation-delay:.2s"/><circle class="dot" cx="21" cy="12" r="2" fill="#667eea" style="animation-delay:.3s"/><circle class="dot" cx="18.5" cy="17.5" r="2" fill="#667eea" style="animation-delay:.4s"/><circle class="dot" cx="12" cy="21" r="2" fill="#667eea" style="animation-delay:.5s"/><circle class="dot" cx="5.5" cy="17.5" r="2" fill="#667eea" style="animation-delay:.6s"/><circle class="dot" cx="3" cy="12" r="2" fill="#667eea" style="animation-delay:.7s"/><circle class="dot" cx="5.5" cy="6.5" r="2" fill="#667eea" style="animation-delay:.8s"/></g></svg><p style="margin-top:16px;color:#667eea;font-size:14px;"><?php _e('AI 正在转写中，请稍候...'); ?></p>';
            return overlay;
        }

        function removeOverlay() {
            var overlay = document.getElementById('ai-loading-overlay');
            if (overlay) overlay.remove();
        }

        // Restore UI function
        function restoreUI() {
            removeOverlay();
            textarea.disabled = false;
            aiButton.innerHTML = '<img src="<?php echo $options->pluginUrl('AiTranscribe/statics/deepseek.png'); ?>" style="width:20px;height:20px;" alt="AI">';
            aiButton.style.pointerEvents = 'auto';
        }

        // Poll for result
        function pollResult(sessionKey, maxAttempts) {
            if (maxAttempts <= 0) {
                restoreUI();
                alert('<?php _e('请求超时，请重试'); ?>');
                return;
            }

            var pollXhr = new XMLHttpRequest();
            pollXhr.open('GET', '<?php echo $actionUrl; ?>?do=poll&key=' + sessionKey, true);
            pollXhr.onreadystatechange = function() {
                if (pollXhr.readyState === 4) {
                    if (pollXhr.status === 200) {
                        try {
                            var response = JSON.parse(pollXhr.responseText);
                            if (response.status === 'completed' && response.data) {
                                restoreUI();
                                textarea.value = response.data;
                                textarea.dispatchEvent(new Event('input'));
                            } else if (response.status === 'error') {
                                restoreUI();
                                alert(response.error || '<?php _e('AI 转写失败'); ?>');
                            } else if (response.status === 'pending') {
                                // Continue polling
                                setTimeout(function() {
                                    pollResult(sessionKey, maxAttempts - 1);
                                }, 2000);
                            } else {
                                restoreUI();
                                alert(response.error || '<?php _e('未知错误'); ?>');
                            }
                        } catch (e) {
                            restoreUI();
                            alert('<?php _e('服务器响应无效'); ?>');
                        }
                    } else {
                        // Retry on network error
                        setTimeout(function() {
                            pollResult(sessionKey, maxAttempts - 1);
                        }, 2000);
                    }
                }
            };
            pollXhr.send();
        }

        aiButton.addEventListener('click', function() {
            var textarea = document.getElementById('text');
            if (!textarea) return;

            var contentText = textarea.value.trim();
            if (!contentText) {
                alert('<?php _e('请先输入一些内容'); ?>');
                return;
            }

            // Disable textarea and show overlay
            var editorContainer = textarea.parentElement;
            if (editorContainer) {
                editorContainer.style.position = 'relative';
                editorContainer.appendChild(createOverlay());
            }
            textarea.disabled = true;
            aiButton.innerHTML = '<span style="font-size:12px;">...</span>';
            aiButton.style.pointerEvents = 'none';

            // Step 1: Submit task
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '<?php echo $actionUrl; ?>?do=submit', true);
            xhr.setRequestHeader('Content-Type', 'application/json');

            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var response = JSON.parse(xhr.responseText);
                            if (response.success && response.sessionKey) {
                                // Step 2: Start polling (max 60 attempts = 2 minutes)
                                setTimeout(function() {
                                    pollResult(response.sessionKey, 60);
                                }, 1000);
                            } else {
                                restoreUI();
                                alert(response.error || '<?php _e('提交失败'); ?>');
                            }
                        } catch (e) {
                            restoreUI();
                            alert('<?php _e('服务器响应无效'); ?>');
                        }
                    } else {
                        restoreUI();
                        alert('<?php _e('请求失败'); ?>');
                    }
                }
            };

            xhr.send(JSON.stringify({
                content: contentText,
                _token: '<?php echo $token; ?>'
            }));
        });
    });
        <?php
    }
}

