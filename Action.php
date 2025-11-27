<?php
/**
 * AI Transcription Action - Handle AI API proxy requests
 *
 * Project: AI Transcribe
 * Author: CuiShuShu <contact@sacredshiptech.com>
 * Website: https://www.cuishushu.com
 * Copyright: Sacred Ship Technologies Inc. https://www.sacredshiptech.com
 * Filename: Action.php
 * Location: usr/plugins/AiTranscribe/
 * Description: Action handler for proxying requests to OpenAI API
 *
 * @package AI Transcribe
 * @author CuiShuShu
 * @version 1.0.0
 * @link https://www.cuishushu.com
 */

namespace TypechoPlugin\AiTranscribe;

use Typecho\Widget;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class Action extends Widget
{
    /**
     * Execute action
     */
    public function execute()
    {
        // Only allow POST requests
        if (!$this->request->isPost()) {
            $this->sendJson(['success' => false, 'error' => '无效的请求方法']);
            return;
        }

        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || empty($input['content'])) {
            $this->sendJson(['success' => false, 'error' => '未提供内容']);
            return;
        }

        // Get plugin config
        $pluginConfig = Options::alloc()->plugin('AiTranscribe');
        
        if (empty($pluginConfig->openaiUrl) || empty($pluginConfig->accessKey)) {
            $this->sendJson(['success' => false, 'error' => '插件未配置']);
            return;
        }

        // Call OpenAI API
        $result = $this->callOpenAI(
            $pluginConfig->openaiUrl,
            $pluginConfig->accessKey,
            $pluginConfig->model ?: 'gpt-4',
            $pluginConfig->systemPrompt ?: '请改写以下文本，返回 JSON 格式：{"result": "文本"}',
            $input['content']
        );

        if ($result['success']) {
            $this->sendJson(['success' => true, 'data' => $result['data']]);
        } else {
            $this->sendJson(['success' => false, 'error' => $result['error']]);
        }
    }

    /**
     * Call OpenAI API
     */
    private function callOpenAI($url, $apiKey, $model, $systemPrompt, $content)
    {
        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $content]
            ],
            'temperature' => 0.7
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey
            ],
            CURLOPT_TIMEOUT => 60
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => 'cURL 错误: ' . $error];
        }

        if ($httpCode !== 200) {
            return ['success' => false, 'error' => 'API 错误: HTTP ' . $httpCode];
        }

        $data = json_decode($response, true);
        if (!$data || !isset($data['choices'][0]['message']['content'])) {
            return ['success' => false, 'error' => 'API 响应无效'];
        }

        // Parse AI response (expecting JSON with "result" field)
        $aiContent = $data['choices'][0]['message']['content'];
        $aiJson = json_decode($aiContent, true);
        
        if ($aiJson && isset($aiJson['result'])) {
            return ['success' => true, 'data' => $aiJson['result']];
        }

        // Fallback: return raw content if not JSON
        return ['success' => true, 'data' => $aiContent];
    }

    /**
     * Send JSON response
     */
    private function sendJson($data)
    {
        $this->response->setContentType('application/json');
        echo json_encode($data);
        exit;
    }

    /**
     * Action entry point
     */
    public function action()
    {
        $this->execute();
    }
}

