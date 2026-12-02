<?php

namespace Tests\Feature;

use Tests\AccountTestCase;

class KeyboardShortcutsTest extends AccountTestCase
{
    /**
     * Verify ingame layout renders expected accesskey attributes for keyboard navigation (#158).
     */
    public function testIngameNavigationMenuHasAccesskeyAttributes(): void
    {
        $response = $this->get('/overview');
        $response->assertOk();

        $content = $response->getContent();
        $this->assertIsString($content);

        foreach (['o', 'r', 'f', 'l', 'm', 't', 's', 'd', 'v', 'g', 'e', 'a', 'h'] as $key) {
            $this->assertStringContainsString('accesskey="' . $key . '"', $content);
        }
    }
}
