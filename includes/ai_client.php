<?php
/**
 * Thin HTTP client for the Python AI microservice (Section 21 of the spec).
 * Every function here returns null on ANY failure (timeout, connection refused,
 * bad JSON, non-200 response) instead of throwing, so calling pages can always
 * fall back to a friendly message rather than a broken page.
 */
require_once __DIR__ . '/../config/config.php';

/**
 * Checks if the AI service is currently reachable. Cheap and fast (short timeout).
 */
function ai_service_is_up(): bool
{
    $ch = curl_init(rtrim(AI_SERVICE_URL, '/') . '/api/health');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 2,
        CURLOPT_CONNECTTIMEOUT => 2,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $response !== false && $httpCode === 200;
}

/**
 * POSTs JSON to an AI service endpoint and returns the decoded JSON response,
 * or null if anything at all went wrong.
 */
function call_ai_service(string $endpoint, array $payload): ?array
{
    $url = rtrim(AI_SERVICE_URL, '/') . '/' . ltrim($endpoint, '/');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => AI_SERVICE_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => AI_SERVICE_TIMEOUT,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlError) {
        error_log('AI service call failed (' . $endpoint . '): ' . $curlError);
        return null;
    }
    if ($httpCode !== 200) {
        error_log('AI service returned non-200 (' . $endpoint . '): HTTP ' . $httpCode);
        return null;
    }

    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('AI service returned invalid JSON (' . $endpoint . ')');
        return null;
    }

    return $decoded;
}

function ai_skill_gap(array $currentSkills, string $careerInterest): ?array
{
    return call_ai_service('/api/skill-gap', [
        'current_skills' => $currentSkills,
        'career_interest' => $careerInterest,
    ]);
}

function ai_recommendations(array $currentSkills, string $careerInterest): ?array
{
    return call_ai_service('/api/recommendations', [
        'current_skills' => $currentSkills,
        'career_interest' => $careerInterest,
    ]);
}
