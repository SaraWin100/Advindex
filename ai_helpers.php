<?php
define('AI_DELAY_SECONDS', 3);
define('AI_BATCH_SIZE', 500);
define('AI_MAX_RETRIES', 5);
define('AI_CURL_TIMEOUT', 120);

function callOpenAiChat(string $apiKey, array $payloadArray): array
{
    $payload = json_encode($payloadArray);
    $attempt = 0;
    $waitSeconds = 30;

    while ($attempt < AI_MAX_RETRIES) {
        $attempt++;

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT => AI_CURL_TIMEOUT,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) ? curl_error($ch) : null;
        curl_close($ch);

        if ($curlError !== null) {
            echo ">> ניסיון $attempt/" . AI_MAX_RETRIES . " — שגיאת תקשורת: $curlError\n";
            if ($attempt < AI_MAX_RETRIES) {
                echo ">> ממתין $waitSeconds שניות לפני ניסיון חוזר...\n";
                sleep($waitSeconds);
                $waitSeconds = min($waitSeconds + 30, 120);
            }
            continue;
        }

        $responseData = json_decode($response, true);

        if ($httpCode === 429 || $httpCode === 503) {
            $message = $responseData['error']['message'] ?? 'rate limit / שרת עמוס';
            echo ">> ניסיון $attempt/" . AI_MAX_RETRIES . " — HTTP $httpCode: $message\n";
            if ($attempt < AI_MAX_RETRIES) {
                echo ">> ממתין $waitSeconds שניות לפני ניסיון חוזר...\n";
                sleep($waitSeconds);
                $waitSeconds = min($waitSeconds + 30, 120);
            }
            continue;
        }

        if (isset($responseData['choices'][0]['message']['content'])) {
            return [
                'ok' => true,
                'content' => $responseData['choices'][0]['message']['content'],
                'data' => $responseData,
            ];
        }

        return [
            'ok' => false,
            'content' => null,
            'data' => $responseData,
        ];
    }

    return [
        'ok' => false,
        'content' => null,
        'data' => null,
    ];
}
