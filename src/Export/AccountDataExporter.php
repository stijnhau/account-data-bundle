<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Export;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\AccountDataBundle\DataMap;
use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;

/**
 * Everything the app holds about a user, for the GDPR's right of access and
 * data portability.
 *
 * Rows are written out from their Doctrine mapping, so a new column is in the
 * export without anyone adding it. Related rows are given by id only: they are
 * either exported in their own right, or not this user's.
 */
final readonly class AccountDataExporter
{
    /**
     * @param iterable<AccountDataProviderInterface> $providers
     * @param iterable<RowFilterInterface>           $filters
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DataMap $map,
        private ClockInterface $clock,
        private iterable $providers,
        private iterable $filters,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function export(AccountDataUserInterface $user): array
    {
        $data = [
            'exportedAt' => $this->clock->now()->format(\DateTimeInterface::ATOM),
            'account' => $this->row($user),
        ];
        foreach ($this->map->exported() as $class => $relations) {
            $data[$this->map->name($class)] = array_map($this->row(...), $this->find($class, $relations, $user));
        }
        foreach ($this->providers as $provider) {
            $data = array_replace($data, $provider->export($user));
        }

        return $data;
    }

    /**
     * @param class-string $class
     * @param list<string> $relations
     *
     * @return list<object>
     */
    private function find(string $class, array $relations, AccountDataUserInterface $user): array
    {
        $metadata = $this->entityManager->getClassMetadata($class);
        $query = $this->entityManager->createQueryBuilder()->select('e')->from($class, 'e')->setParameter('user', $user);
        foreach ($relations as $relation) {
            $query->orWhere($metadata->isCollectionValuedAssociation($relation) ? ":user MEMBER OF e.$relation" : "e.$relation = :user");
        }
        foreach ($metadata->getIdentifierFieldNames() as $identifier) {
            $query->addOrderBy('e.'.$identifier);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(object $entity): array
    {
        $metadata = $this->entityManager->getClassMetadata($entity::class);
        $hidden = $this->map->hidden($metadata->getName());

        $row = [];
        foreach ($metadata->getFieldNames() as $field) {
            if (!\in_array($field, $hidden, true)) {
                $row[$field] = $this->value($metadata->getFieldValue($entity, $field));
            }
        }
        foreach ($metadata->getAssociationMappings() as $name => $mapping) {
            if ($mapping->isToOneOwningSide() && !\in_array($name, $hidden, true)) {
                $row[$name] = $this->identifier($metadata->getFieldValue($entity, $name));
            }
        }
        foreach ($this->filters as $filter) {
            $row = $filter->filter($entity, $row);
        }

        return $row;
    }

    private function identifier(?object $related): mixed
    {
        if (null === $related) {
            return null;
        }
        $identifier = $this->entityManager->getUnitOfWork()->getEntityIdentifier($related);

        return 1 === \count($identifier) ? current($identifier) : $identifier;
    }

    private function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::ATOM),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            \is_array($value) => array_map($this->value(...), $value),
            // Nothing sensible to write out: a provider can.
            \is_object($value), \is_resource($value) => null,
            default => $value,
        };
    }
}
