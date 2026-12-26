<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Enum\FixedPageEnum;
use App\Exception\ImportStoppedException;
use App\Service\StaticPageAddressChecker;

/** The addresses of the taken over pages: each only once, and none that hides a part of this website. */
final class PageAddresses
{
    /** @var array<string, true> */
    private array $taken = [];

    public function __construct(private readonly StaticPageAddressChecker $checker)
    {
    }

    /**
     * @param string $name such as "Links" or "Links/"
     *
     * @return string such as "/Links/"
     *
     * @throws ImportStoppedException
     */
    public function take(string $name, string $title): string
    {
        $name = trim($name, '/');
        $address = '/' . $name . '/';
        $fixed = FixedPageEnum::tryFromAddress($address);
        $key = mb_strtolower($address);
        if (isset($this->taken[$key]) || ($fixed === null && $this->checker->isTaken($name))) {
            throw new ImportStoppedException(sprintf('The page "%s" has the address %s, which this website needs. Give it another one on the old website.', $title, $address));
        }
        $this->taken[$key] = true;

        return $fixed->value ?? $address;
    }
}
