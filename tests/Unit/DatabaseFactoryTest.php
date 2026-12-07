<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\DatabaseFactory;
use PHPUnit\Framework\TestCase;

class DatabaseFactoryTest extends TestCase
{
    public function testRelativePathsResolveFromProjectRootRegardlessOfWorkingDirectory(): void
    {
        $root = dirname(__DIR__, 2);
        $expected = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'helpdesk.sqlite';
        $cwd = getcwd();
        self::assertIsString($cwd);
        chdir(sys_get_temp_dir());
        try {
            self::assertSame($expected, DatabaseFactory::sqlitePath('database/helpdesk.sqlite'));
            self::assertSame($expected, DatabaseFactory::sqlitePath('database\\helpdesk.sqlite'));
        } finally {
            chdir($cwd);
        }
    }

    public function testAbsolutePathsAndMemoryArePreserved(): void
    {
        foreach ([':memory:', '/tmp/helpdesk.sqlite', 'C:\\helpdesk\\database.sqlite', 'C:/helpdesk/database.sqlite', '\\\\server\\share\\helpdesk.sqlite'] as $path) {
            self::assertSame($path, DatabaseFactory::sqlitePath($path));
        }
    }

    public function testEmptyPathIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DatabaseFactory::sqlitePath('');
    }
}
