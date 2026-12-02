<?php

namespace OGame\GameMessages;

use OGame\GameMessages\Abstracts\GameMessage;

class UniverseBroadcast extends GameMessage
{
    protected function initialize(): void
    {
        $this->key = 'universe_broadcast';
        $this->params = ['subject', 'message'];
        $this->tab = 'universe';
        $this->subtab = 'universe';
    }

    /**
     * Return localized sender label with the broadcasting administrator name.
     */
    public function getFrom(): string
    {
        $raw = $this->message->params ?? [];
        $senderName = is_string($raw['sender_name'] ?? null) && $raw['sender_name'] !== ''
            ? $raw['sender_name']
            : 'Admin';

        return __('t_messages.' . $this->key . '.from', ['sender_name' => $senderName]);
    }

    /**
     * Return broadcast subject with game placeholders resolved.
     */
    public function getSubject(): string
    {
        $params = $this->extractStringParams();
        $translatedSubject = __('t_messages.' . $this->key . '.subject', $params);

        return $this->replacePlaceholders($translatedSubject);
    }

    /**
     * Return HTML-escaped broadcast body with line breaks and game placeholders resolved.
     */
    public function getBody(): string
    {
        $params = $this->extractStringParams();
        $params['message'] = e($params['message']);

        $translatedBody = nl2br(__('t_messages.' . $this->key . '.body', $params));

        return $this->replacePlaceholders($translatedBody);
    }

    /**
     * Extract string-only parameters safely for translation substitution.
     *
     * @return array<string, string>
     */
    private function extractStringParams(): array
    {
        $raw = $this->message->params ?? [];
        $stringParams = [];

        foreach ($this->params as $param) {
            $value = $raw[$param] ?? null;
            $stringParams[$param] = is_string($value) ? $value : '?undefined?';
        }

        return $stringParams;
    }
}
