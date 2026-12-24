<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use Illuminate\Contracts\Container\Container;

/** The registered personal-data sources, in a fixed order (Sprint 31D). */
final readonly class PersonalDataSources
{
    public const TAG = 'uwh.personal-data';

    public function __construct(private Container $container) {}

    /** @return list<PersonalDataSource> */
    public function all(): array
    {
        $sources = [];
        foreach ($this->container->tagged(self::TAG) as $source) {
            if ($source instanceof PersonalDataSource) {
                $sources[] = $source;
            }
        }

        return $sources;
    }
}
