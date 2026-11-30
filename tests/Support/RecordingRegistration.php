<?php

declare(strict_types=1);

namespace Rasuvaeff\Understudy\Psalm\Tests\Support;

use Psalm\Plugin\RegistrationInterface;

/** @internal */
final class RecordingRegistration implements RegistrationInterface
{
    /** @var list<class-string> */
    public array $hooks = [];
    /** @var list<string> */
    public array $stubs = [];

    #[\Override]
    public function addStubFile(string $file_name): void
    {
        $this->stubs[] = $file_name;
    }

    #[\Override]
    public function registerHooksFromClass(string $handler): void
    {
        $this->hooks[] = $handler;
    }
}
