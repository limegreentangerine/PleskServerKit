<?php

namespace PleskServerKit\Tests\Project;

use PHPUnit\Framework\TestCase;
use PleskServerKit\Project\EnvFile;

class EnvFileTest extends TestCase
{
    public function testReplacesExistingKeysAndAppendsNewOnes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "# Database Credentials\nDB_USERNAME=\nDB_PASSWORD=old\nDB_DATABASE_EXTRA=keep\n\nCONCRETE5_ENV=live");

        EnvFile::set($file, ['DB_USERNAME' => 'user', 'DB_PASSWORD' => 'a-b_c.d+e', 'FTP_PASSWORD' => 'has space#']);

        $this->assertSame(
            "# Database Credentials\nDB_USERNAME=user\nDB_PASSWORD=a-b_c.d+e\nDB_DATABASE_EXTRA=keep\n\nCONCRETE5_ENV=live\nFTP_PASSWORD=\"has space#\"\n",
            file_get_contents($file),
        );
        unlink($file);
    }

    public function testCreatesMissingFile(): void
    {
        $file = sys_get_temp_dir() . '/env-' . bin2hex(random_bytes(4));

        EnvFile::set($file, ['DB_HOSTNAME' => 'localhost']);

        $this->assertSame("DB_HOSTNAME=localhost\n", file_get_contents($file));
        $this->assertSame(0600, fileperms($file) & 0777);
        unlink($file);
    }
}
