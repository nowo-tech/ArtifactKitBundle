<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;

use function str_starts_with;

/**
 * Completes the kit's mapping when Doctrine loads it (contract 3.1): the table and index names get the configured
 * prefix (REQ-ORM-002), and on MySQL / MariaDB every key column (scope, public id, person keys, token id, content
 * reference, open-read subject, artifact and ticket) is binary NO PAD (`utf8mb4_0900_bin` / `utf8mb4_nopad_bin`), so
 * `Bob` never matches `bob ` (REQ-SEC-006, contract 2.1). PostgreSQL and SQLite compare exactly by default.
 */
final readonly class SchemaMetadataListener
{
    /** Namespace of the bundle's entities. */
    private const ENTITY_NAMESPACE = 'Nowo\\ArtifactKitBundle\\Infrastructure\\Doctrine\\Entity\\';

    /** Exact-key columns (by field name). */
    private const EXACT_FIELDS = ['publicId', 'scopeKey', 'creatorKey', 'deletedBy', 'blockedBy', 'authorKey', 'tokenId', 'contentReference', 'subjectKind', 'subjectKey', 'artifact', 'ticketId'];

    /**
     * @param string $prefix the table prefix (`doctrine.table_prefix`)
     */
    public function __construct(private string $prefix)
    {
    }

    /**
     * Applies the prefix and the collations to the bundle's entities.
     */
    public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
    {
        $metadata = $args->getClassMetadata();
        if (!str_starts_with($metadata->getName(), self::ENTITY_NAMESPACE)) {
            return;
        }
        $this->prefix($metadata);

        $platform = $args->getObjectManager()->getConnection()->getDatabasePlatform();
        if (!$platform instanceof AbstractMySQLPlatform) {
            return;
        }
        $collation = $platform instanceof MariaDBPlatform ? 'utf8mb4_nopad_bin' : 'utf8mb4_0900_bin';
        foreach (self::EXACT_FIELDS as $field) {
            if (isset($metadata->fieldMappings[$field])) {
                $metadata->fieldMappings[$field]->options = ['charset' => 'utf8mb4', 'collation' => $collation] + ($metadata->fieldMappings[$field]->options ?? []);
            }
        }
    }

    /**
     * Prefixes the table, index and unique-constraint names.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function prefix(ClassMetadata $metadata): void
    {
        $table         = $metadata->table;
        $table['name'] = $this->prefix . $metadata->getTableName();
        foreach (['indexes', 'uniqueConstraints'] as $kind) {
            $renamed = [];
            foreach ($table[$kind] ?? [] as $name => $definition) {
                $renamed[$this->prefix . $name] = $definition;
            }
            if ($renamed !== []) {
                $table[$kind] = $renamed;
            }
        }
        $metadata->table = $table;
    }
}
