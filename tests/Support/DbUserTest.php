<?php

namespace PleskServerKit\Tests\Support;

use PHPUnit\Framework\TestCase;
use PleskServerKit\Support\DbUser;

class DbUserTest extends TestCase
{
    public function testUsesFirstLabelAndTwelveRandomCharacters(): void
    {
        $this->assertMatchesRegularExpression('/^newsletter_[a-z0-9]{12}$/', DbUser::forDomain('newsletter.uats2.co.uk'));
        $this->assertMatchesRegularExpression('/^my_site_[a-z0-9]{12}$/', DbUser::forDomain('My-Site.com'));
        $this->assertMatchesRegularExpression('/^bbc_[a-z0-9]{12}$/', DbUser::forDomain('www.bbc.co.uk'));
        $this->assertMatchesRegularExpression('/^wwwsite_[a-z0-9]{12}$/', DbUser::forDomain('wwwsite.com'));
        $this->assertNotSame(DbUser::forDomain('a.com'), DbUser::forDomain('a.com'));
    }

    public function testStaysWithinMysqlLimit(): void
    {
        $user = DbUser::forDomain(str_repeat('a', 40) . '.com');

        $this->assertSame(32, strlen($user));
        $this->assertMatchesRegularExpression('/^a{30}_[a-z0-9]$/', $user);
    }
}
