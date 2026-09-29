<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use ReflectionNamedType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Every date column stores a UTC instant (datetime_utc_immutable): the value
 * written never depends on the server's default timezone, and the hour that
 * repeats when daylight saving time ends cannot collapse two instants into one.
 * See docs/architecture/database-and-migrations.md ("Date Fields").
 */
final class DateTimeMappingTest extends KernelTestCase
{
    public function testEveryDateFieldIsMappedAsUtcInstant(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $dateFields = [];
        $violations = [];
        foreach ($entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->getFieldNames() as $fieldName) {
                $type = $metadata->getReflectionProperty($fieldName)?->getType();
                if (!$type instanceof ReflectionNamedType || !is_a($type->getName(), DateTimeInterface::class, true)) {
                    continue;
                }

                $field = $metadata->getName() . '::$' . $fieldName;
                $dateFields[] = $field;
                $mappedType = $metadata->getFieldMapping($fieldName)->type;
                if ($mappedType !== Types::DATETIME_UTC_IMMUTABLE) {
                    $violations[] = $field . ' is mapped as ' . $mappedType;
                }
            }
        }

        self::assertNotEmpty($dateFields, 'No date fields found; the reflection lookup is broken.');
        self::assertSame([], $violations);
    }
}
