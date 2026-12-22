<?php
declare(strict_types=1);

/**
 * Lapisan AI untuk chatbot. Menyokong dua penyedia melalui API serasi OpenAI:
 *   - gemini : https://generativelanguage.googleapis.com/v1beta/openai/
 *   - groq   : https://api.groq.com/openai/v1/
 * Penyedia & model dipilih di Staf > Tetapan. Kunci API dalam app/config.php.
 */

const AI_LALAI = [
    'AI_PENYEDIA' => 'gemini',
    'GEMINI_MODEL' => 'gemini-3.5-flash-lite',
    'GEMINI_MODEL_SANDARAN' => 'gemini-3.8-flash',
    'GROQ_MODEL' => 'openai/gpt-oss-20b',
    'GROQ_MODEL_SANDARAN' => 'openai/gpt-oss-120b',
];
function tetapan_ai(string $k): string { return tetapan($k) ?: (AI_LALAI[$k] ?? ''); }

function ai_penyedia(): array {
    $p = tetapan_ai('AI_PENYEDIA') === 'groq' ? 'groq' : 'gemini';
    return $p === 'groq'
        ? ['nama' => 'groq', 'url' => 'https://api.groq.com/openai/v1/', 'kunci' => trim((string)config('groq.api_key')),
           'model' => [tetapan_ai('GROQ_MODEL'), tetapan_ai('GROQ_MODEL_SANDARAN')]]
        : ['nama' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/openai/', 'kunci' => trim((string)config('gemini.api_key')),
           'model' => [tetapan_ai('GEMINI_MODEL'), tetapan_ai('GEMINI_MODEL_SANDARAN')]];
}

/**
 * Hantar perbualan kepada AI. Cuba model utama, kemudian model sandaran.
 * Pulangkan teks jawapan, atau null jika gagal (ralat dalam $GLOBALS['ai_ralat']).
 */
function ai_chat(array $mesej, bool $json = true, int $maksToken = 600): ?string {
    $p = ai_penyedia();
    $GLOBALS['ai_ralat'] = [];
    if ($p['kunci'] === '') { $GLOBALS['ai_ralat'][] = $p['nama'] . '.api_key kosong dalam app/config.php.'; return null; }

    foreach (array_values(array_unique(array_filter($p['model']))) as $m) {
        $badan = ['model' => $m, 'messages' => $mesej, 'temperature' => 0.2, 'max_tokens' => max($maksToken, 2000)];
        if ($p['nama'] === 'groq') {
            if ($json) $badan['response_format'] = ['type' => 'json_object'];
            if (stripos($m, 'gpt-oss') !== false) $badan['reasoning_effort'] = 'low';
        } else {
            $badan['reasoning_effort'] = 'low';   // kurangkan "thinking" supaya laju & jimat token
        }
        $ch = curl_init($p['url'] . 'chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($badan, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $p['kunci']],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $res = curl_exec($ch);
        $kod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlRalat = curl_error($ch);
        curl_close($ch);
        if ($res !== false && $kod === 200) {
            $j = json_decode((string)$res, true);
            $teks = $j['choices'][0]['message']['content'] ?? null;
            if (is_string($teks) && trim($teks) !== '') return $teks;
            $GLOBALS['ai_ralat'][] = "$m → jawapan kosong";
            continue;
        }
        $e = json_decode((string)$res, true);
        $e = is_array($e) && isset($e[0]) ? $e[0] : $e;   // Gemini kadangkala pulangkan senarai
        $mesejRalat = $res === false ? 'sambungan gagal: ' . $curlRalat
            : (($e['error']['message'] ?? '') ?: substr((string)$res, 0, 200));
        $GLOBALS['ai_ralat'][] = "$m → HTTP $kod: $mesejRalat";
        error_log('AI ' . $p['nama'] . " $m gagal (HTTP $kod): " . substr((string)$res, 0, 300));
        if ($kod === 401 || $kod === 403) break;   // kunci salah — model lain pun akan gagal
    }
    return null;
}

/** Senarai model yang boleh digunakan oleh kunci API penyedia semasa. */
function ai_senarai_model(): array {
    $p = ai_penyedia();
    $ch = curl_init($p['url'] . 'models');
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $p['kunci']], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $res = curl_exec($ch); $kod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($res === false) throw new RuntimeException('Sambungan gagal: ' . $err);
    $j = json_decode((string)$res, true);
    $j = is_array($j) && isset($j[0]) ? $j[0] : $j;
    if ($kod !== 200) throw new RuntimeException('HTTP ' . $kod . ': ' . ($j['error']['message'] ?? substr((string)$res, 0, 200)));
    $m = array_map(fn($x) => preg_replace('~^models/~', '', (string)$x), array_column($j['data'] ?? [], 'id'));
    if ($p['nama'] === 'gemini') $m = array_values(array_filter($m, fn($x) => str_starts_with($x, 'gemini') && !preg_match('~embedding|tts|image|audio|live~', $x)));
    sort($m);
    return $m;
}

/** Ambil objek JSON daripada teks (buang ```json … ``` atau teks di sekeliling). */
function ai_json(string $teks): ?array {
    $teks = trim(preg_replace('~^```(?:json)?\s*|\s*```$~i', '', trim($teks)));
    $j = json_decode($teks, true);
    if (is_array($j)) return $j;
    $a = strpos($teks, '{'); $b = strrpos($teks, '}');
    if ($a === false || $b === false || $b <= $a) return null;
    $j = json_decode(substr($teks, $a, $b - $a + 1), true);
    return is_array($j) ? $j : null;
}
