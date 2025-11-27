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
 * Description: Action handler for proxying requests to OpenAI API (async mode)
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
     * Temp storage directory
     */
    private static function getTempDir()
    {
        $dir = __TYPECHO_ROOT_DIR__ . '/usr/plugins/AiTranscribe/temp/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Generate session key
     */
    private static function generateSessionKey()
    {
        return 'ai_' . bin2hex(random_bytes(16));
    }

    /**
     * Get task file path
     */
    private static function getTaskFile($sessionKey)
    {
        return self::getTempDir() . $sessionKey . '.json';
    }

    /**
     * Save task data
     */
    private static function saveTask($sessionKey, $data)
    {
        file_put_contents(self::getTaskFile($sessionKey), json_encode($data));
    }

    /**
     * Load task data
     */
    private static function loadTask($sessionKey)
    {
        $file = self::getTaskFile($sessionKey);
        if (file_exists($file)) {
            return json_decode(file_get_contents($file), true);
        }
        return null;
    }

    /**
     * Delete task
     */
    private static function deleteTask($sessionKey)
    {
        $file = self::getTaskFile($sessionKey);
        if (file_exists($file)) {
            unlink($file);
        }
    }

    /**
     * Clean old tasks (older than 10 minutes)
     */
    private static function cleanOldTasks()
    {
        $dir = self::getTempDir();
        $files = glob($dir . 'ai_*.json');
        $now = time();
        foreach ($files as $file) {
            if ($now - filemtime($file) > 600) {
                unlink($file);
            }
        }
    }

    /**
     * Execute action
     */
    public function execute()
    {
        $action = $this->request->get('do', 'submit');

        switch ($action) {
            case 'submit':
                $this->handleSubmit();
                break;
            case 'poll':
                $this->handlePoll();
                break;
            case 'process':
                $this->handleProcess();
                break;
            default:
                $this->sendJson(['success' => false, 'error' => '未知操作']);
        }
    }

    /**
     * Handle submit - create task and return session key
     */
    private function handleSubmit()
    {
        if (!$this->request->isPost()) {
            $this->sendJson(['success' => false, 'error' => '无效的请求方法']);
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || empty($input['content'])) {
            $this->sendJson(['success' => false, 'error' => '未提供内容']);
            return;
        }

        $pluginConfig = Options::alloc()->plugin('AiTranscribe');
        if (empty($pluginConfig->openaiUrl) || empty($pluginConfig->accessKey)) {
            $this->sendJson(['success' => false, 'error' => '插件未配置']);
            return;
        }

        // Clean old tasks
        self::cleanOldTasks();

        // Generate session key and save task
        $sessionKey = self::generateSessionKey();
        self::saveTask($sessionKey, [
            'status' => 'pending',
            'content' => $input['content'],
            'created' => time()
        ]);

        // Trigger background processing via self-request
        $this->triggerBackgroundProcess($sessionKey);

        // Return session key immediately
        $this->sendJson([
            'success' => true,
            'sessionKey' => $sessionKey,
            'status' => 'pending'
        ]);
    }

    /**
     * Trigger background process
     */
    private function triggerBackgroundProcess($sessionKey)
    {
        $options = Options::alloc();
        $processUrl = $options->index . '/action/ai-transcribe?do=process&key=' . $sessionKey;

        // Use non-blocking request to trigger processing
        $ch = curl_init($processUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => 500,  // Very short timeout, just trigger
            CURLOPT_CONNECTTIMEOUT_MS => 500,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FOLLOWLOCATION => true
        ]);
        @curl_exec($ch);
        curl_close($ch);
    }

    /**
     * Handle poll - check task status
     */
    private function handlePoll()
    {
        $sessionKey = $this->request->get('key', '');
        if (empty($sessionKey) || !preg_match('/^ai_[a-f0-9]{32}$/', $sessionKey)) {
            $this->sendJson(['success' => false, 'error' => '无效的会话']);
            return;
        }

        $task = self::loadTask($sessionKey);
        if (!$task) {
            $this->sendJson(['success' => false, 'error' => '任务不存在']);
            return;
        }

        if ($task['status'] === 'completed') {
            // Delete task after successful retrieval
            self::deleteTask($sessionKey);
            $this->sendJson([
                'success' => true,
                'status' => 'completed',
                'data' => $task['result']
            ]);
        } elseif ($task['status'] === 'error') {
            self::deleteTask($sessionKey);
            $this->sendJson([
                'success' => false,
                'status' => 'error',
                'error' => $task['error']
            ]);
        } else {
            $this->sendJson([
                'success' => true,
                'status' => 'pending'
            ]);
        }
    }

    /**
     * Handle process - background AI processing
     */
    private function handleProcess()
    {
        $sessionKey = $this->request->get('key', '');
        if (empty($sessionKey) || !preg_match('/^ai_[a-f0-9]{32}$/', $sessionKey)) {
            exit;
        }

        $task = self::loadTask($sessionKey);
        if (!$task || $task['status'] !== 'pending') {
            exit;
        }

        // Mark as processing
        $task['status'] = 'processing';
        self::saveTask($sessionKey, $task);

        // Close connection and continue in background
        if (function_exists('fastcgi_finish_request')) {
            // Send minimal response
            header('Content-Type: text/plain');
            echo 'OK';
            fastcgi_finish_request();
        } else {
            // Fallback: close connection manually
            ignore_user_abort(true);
            set_time_limit(120);
            
            header('Connection: close');
            header('Content-Length: 2');
            header('Content-Type: text/plain');
            echo 'OK';
            
            if (ob_get_level()) {
                ob_end_flush();
            }
            flush();
        }

        // Now process in background
        $pluginConfig = Options::alloc()->plugin('AiTranscribe');
        $result = $this->callOpenAI(
            $pluginConfig->openaiUrl,
            $pluginConfig->accessKey,
            $pluginConfig->model ?: 'gpt-4',
            $pluginConfig->systemPrompt ?: '请改写以下文本，返回 JSON 格式：{"result": "文本"}',
            $task['content']
        );

        if ($result['success']) {
            $task['status'] = 'completed';
            $task['result'] = $result['data'];
        } else {
            $task['status'] = 'error';
            $task['error'] = $result['error'];
        }

        self::saveTask($sessionKey, $task);
        exit;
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
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => true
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

        $aiContent = $data['choices'][0]['message']['content'];
        $aiJson = json_decode($aiContent, true);
        
        if ($aiJson && isset($aiJson['result'])) {
            return ['success' => true, 'data' => $aiJson['result']];
        }

        return ['success' => true, 'data' => $aiContent];
    }

    /**
     * Send JSON response
     */
    private function sendJson($data)
    {
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        header('X-Accel-Buffering: no');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        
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
