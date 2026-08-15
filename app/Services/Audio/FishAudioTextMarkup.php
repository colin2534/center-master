<?php

namespace App\Services\Audio;

class FishAudioTextMarkup
{
    /**
     * Add restrained Fish Audio performance directions to a storybook line.
     * Explicit square-bracket directions always take priority over inference.
     */
    public function forStorybookShot(array $shot): string
    {
        $text = trim((string) ($shot['voice_text'] ?? $shot['voiceText'] ?? $shot['english'] ?? ''));
        if ($text === '') {
            return '';
        }

        if ($this->hasExplicitDirection($text)) {
            return $text;
        }

        $text = $this->replaceExplicitCues($text);
        $text = preg_replace('/\s*(?:\.\.\.|…+)\s*/u', ' [pause] ', $text) ?? $text;
        $text = $this->normalizeSpacing($text);

        $emotionTag = $this->emotionTag((string) ($shot['voice_emotion'] ?? $shot['voiceEmotion'] ?? $shot['emotion'] ?? ''));
        if ($emotionTag !== null) {
            $text = '['.$emotionTag.'] '.$text;
        }

        return trim($text);
    }

    private function hasExplicitDirection(string $text): bool
    {
        return preg_match('/\[[a-z][a-z ]*\]/i', $text) === 1;
    }

    private function replaceExplicitCues(string $text): string
    {
        $cues = [
            '/\((?:sighs?|sighing)\)/i' => '[sighing]',
            '/\((?:laughs?|laughing)\)/i' => '[laughing]',
            '/\((?:chuckles?|chuckling)\)/i' => '[chuckling]',
            '/\((?:sobs?|sobbing|cries|crying)\)/i' => '[sobbing]',
            '/\((?:clears? (?:his |her |their )?throat|clear throat)\)/i' => '[clear throat]',
            '/\((?:pants?|panting)\)/i' => '[panting]',
            '/\((?:groans?|groaning)\)/i' => '[groaning]',
            '/[（(](?:叹气|轻叹)[）)]/u' => '[sighing]',
            '/[（(](?:笑|大笑)[）)]/u' => '[laughing]',
            '/[（(](?:抽泣|哭泣)[）)]/u' => '[sobbing]',
            '/[（(](?:清嗓|清嗓子)[）)]/u' => '[clear throat]',
            '/[（(](?:喘气|气喘吁吁)[）)]/u' => '[panting]',
        ];

        foreach ($cues as $pattern => $replacement) {
            $text = preg_replace($pattern, ' '.$replacement.' ', $text) ?? $text;
        }

        return $text;
    }

    private function emotionTag(string $emotion): ?string
    {
        $emotion = mb_strtolower(trim($emotion));
        if ($emotion === '' || $this->containsAny($emotion, ['自然', '中性', '平常', 'neutral'])) {
            return null;
        }

        $rules = [
            'angry' => ['生气', '愤怒', '恼火', '发火', 'angry'],
            'sad' => ['难过', '悲伤', '失落', '伤心', '沮丧', '委屈', 'sad'],
            'embarrassed' => ['尴尬', '害羞', '窘迫', '不好意思', 'embarrassed'],
            'whispering' => ['耳语', '低声', '小声', '悄悄', '秘密', 'whisper'],
            'excited' => ['开心', '兴奋', '惊喜', '激动', '自豪', '骄傲', '欢快', 'excited'],
            'soft' => ['温柔', '亲切', '安慰', '治愈', '温暖', '柔和', '慈爱', 'soft'],
            'breathy' => ['紧张', '疲惫', '虚弱', '气喘', 'breathy'],
            'emphasis' => ['强调', '坚定', '严肃', '郑重', 'emphasis'],
        ];

        foreach ($rules as $tag => $keywords) {
            if ($this->containsAny($emotion, $keywords)) {
                return $tag;
            }
        }

        return null;
    }

    private function containsAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($text, mb_strtolower($keyword))) {
                return true;
            }
        }

        return false;
    }

    private function normalizeSpacing(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}

