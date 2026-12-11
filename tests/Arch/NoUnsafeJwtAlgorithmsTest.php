<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// Prompt 18 security review L6: minishlink/web-push (VAPID signing) pulls in web-token/jwt-library, which ships the
// unsecured "none" algorithm and RSA1_5. They are only reachable through VAPID signing (ES256); this test keeps any
// application code from ever using them, for example to verify an incoming token.

test('no application code uses the unsecured "none" or the RSA1_5 JWT algorithms', function () {
    $hits = [];
    foreach (Finder::create()->files()->name('*.php')->in([dirname(__DIR__, 2).'/app', dirname(__DIR__, 2).'/config', dirname(__DIR__, 2).'/routes']) as $file) {
        if (preg_match('/Jose\\\\Component\\\\Signature\\\\Algorithm\\\\(None|RSA15)\b|Jose\\\\Component\\\\Encryption\\\\Algorithm\\\\KeyEncryption\\\\RSA15\b/', $file->getContents()) === 1) {
            $hits[] = $file->getRelativePathname();
        }
    }

    expect($hits)->toBe([]);
});
