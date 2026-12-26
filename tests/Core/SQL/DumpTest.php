<?php

use PHP_Library\Core\SQL\Dump;

beforeEach(function () {
    $this->dir = temp_dir('dump');
});

afterEach(function () {
    remove_dir($this->dir);
});

it('records an error when no databases are configured', function () {
    $dump = new Dump(['destination' => $this->dir]);

    expect($dump->has_errors())->toBeTrue()
        ->and($dump->get_error())->toContain('Set databases for dumping');
});

it('refuses to run without databases', function () {
    expect(new Dump(['destination' => $this->dir])->mysql())->toBeFalse();
});

it('does not execute a shell command injected through the database name', function () {
    $probe = $this->dir.'injected';

    $dump = new Dump([
        'command' => 'true',
        'destination' => $this->dir,
        'databases' => ['safe; touch '.$probe.' #'],
    ]);

    $dump->mysql(true);

    expect(file_exists($probe))->toBeFalse();
});

it('does not execute a shell command injected through the host', function () {
    $probe = $this->dir.'injected_host';

    $dump = new Dump([
        'command' => 'true',
        'destination' => $this->dir,
        'connection' => ['host' => 'localhost; touch '.$probe.' #'],
        'databases' => ['db'],
    ]);

    $dump->mysql(true);

    expect(file_exists($probe))->toBeFalse();
});

it('keeps the password out of recorded file paths', function () {
    $password = 'sup3rs3cret';
    $dump = new Dump([
        'command' => 'true',
        'destination' => $this->dir,
        'connection' => ['password' => $password],
        'databases' => ['db'],
    ]);

    $dump->mysql(true);

    $recorded = implode(' ', $dump->get_file());

    expect(str_contains($recorded, $password))->toBeFalse();
});

it('passes the password through the child environment and preserves both output modes', function () {
    $password = 'dump-password-sentinel';
    $sql = "-- fixture dump\nSELECT 1;\n";
    $command = $this->dir.'fake-mysqldump';
    $script = <<<'SH'
#!/bin/sh
if [ "$MYSQL_PWD" != "__EXPECTED_PASSWORD__" ]; then
    exit 23
fi
if [ "$#" -ne 3 ] || [ "$1" != 'app' ] || [ "$2" != '--user=backup' ] || [ "$3" != '--host=db.local' ]; then
    exit 24
fi
printf '%s\n' '-- fixture dump' 'SELECT 1;'
SH;
    $script = str_replace('__EXPECTED_PASSWORD__', $password, $script);

    file_put_contents($command, $script);
    chmod($command, 0700);

    $overrideDestination = $this->dir.'override/';
    mkdir($overrideDestination);
    $overrideDump = new Dump([
        'command' => $command,
        'destination' => $overrideDestination,
        'connection' => [
            'host' => 'db.local',
            'username' => 'backup',
            'password' => $password,
        ],
        'databases' => ['app'],
    ]);

    expect($overrideDump->mysql(true))->toBeTrue()
        ->and($overrideDump->get_file())->toBe([$overrideDestination.'app.sql'])
        ->and(file_get_contents($overrideDestination.'app.sql'))->toBe($sql)
        ->and($overrideDump->get_success())->toBe(['Database app is dumped'])
        ->and($overrideDump->get_error())->toBe([]);

    $timestampedDestination = $this->dir.'timestamped/';
    mkdir($timestampedDestination);
    $timestampedDump = new Dump([
        'command' => $command,
        'destination' => $timestampedDestination,
        'connection' => [
            'host' => 'db.local',
            'username' => 'backup',
            'password' => $password,
        ],
        'databases' => ['app'],
    ]);

    expect($timestampedDump->mysql())->toBeTrue()
        ->and($timestampedDump->get_file())->toHaveCount(1)
        ->and($timestampedDump->get_file()[0])->toStartWith($timestampedDestination.'mysqldump/')
        ->and(basename($timestampedDump->get_file()[0]))->toMatch('/^\d{12}_-_app\.sql$/')
        ->and(file_get_contents($timestampedDump->get_file()[0]))->toBe($sql)
        ->and($timestampedDump->get_success())->toBe(['Database app is dumped'])
        ->and($timestampedDump->get_error())->toBe([]);
});

it('reports a failed dump rather than throwing when the file never appears', function () {
    $password = 'failure-password-sentinel';
    $dump = new Dump([
        'command' => 'true',
        'destination' => $this->dir.'missing/',
        'connection' => ['password' => $password],
        'databases' => ['nodb'],
    ]);

    expect($dump->mysql(true))->toBeFalse()
        ->and($dump->has_errors())->toBeTrue()
        ->and(implode(' ', $dump->get_error()))->toContain('Failed to dump')
        ->and(is_file($dump->get_file()[0]))->toBeFalse()
        ->and(str_contains(implode(' ', $dump->get_error()), $password))->toBeFalse();
});

it('records failure without throwing when the dump output is empty', function () {
    // A zero-byte output is a failed dump even though the path exists.
    $dump = new Dump([
        'command' => 'true',
        'destination' => $this->dir,
        'databases' => ['nodb'],
    ]);

    expect($dump->mysql(true))->toBeFalse()
        ->and($dump->has_errors())->toBeTrue()
        ->and($dump->get_error())->toContain('Failed to dump nodb database');
});

it('drives the unavailable-proc-open branch through testing mode', function () {
    $dump = new Dump(['destination' => $this->dir, 'databases' => ['db']]);
    $dump->turn_on();

    expect($dump->mysql(true))->toBeFalse();
});

it('dumps a real database', function () {
    $dump = new Dump([
        'destination' => $this->dir,
        'connection' => [
            'host' => getenv('PHPLIB_MYSQL_HOST') ?: 'localhost',
            'username' => getenv('PHPLIB_MYSQL_USER') ?: 'root',
            'password' => getenv('PHPLIB_MYSQL_PASS') ?: '',
        ],
        'databases' => [getenv('PHPLIB_MYSQL_NAME') ?: 'mysql'],
    ]);

    expect($dump->mysql(true))->toBeTrue();
})->skip(! getenv('PHPLIB_MYSQL'), 'set PHPLIB_MYSQL=1 to run live MySQL tests');
