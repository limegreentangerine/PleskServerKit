<?php

namespace PleskServerKit\Tests\Support;

use PHPUnit\Framework\TestCase;
use PleskServerKit\Support\Password;

class PasswordTest extends TestCase
{
    public function testHasEveryCharacterClassAndNeedsNoEnvQuoting(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $password = Password::generate();

            $this->assertSame(24, strlen($password));
            $this->assertMatchesRegularExpression('/[a-z]/', $password);
            $this->assertMatchesRegularExpression('/[A-Z]/', $password);
            $this->assertMatchesRegularExpression('/[0-9]/', $password);
            $this->assertMatchesRegularExpression('/[-_.+]/', $password);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9._\-+]+$/', $password);
        }
    }
}
