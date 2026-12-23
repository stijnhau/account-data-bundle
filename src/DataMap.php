<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Stijnhau\AccountDataBundle\Model\AccountDataUserInterface;

/**
 * Which rows are a user's own, from the bundle's "data" option.
 *
 * A row that merely mentions a user isn't necessarily theirs to see (who
 * reported them, who blocked them), so every relation to the user is either
 * exported or left out with a reason. problems() finds the ones nobody decided
 * on: assert that it returns [] in a test, and a new entity can't be forgotten.
 */
final readonly class DataMap
{
    /**
     * @param class-string<AccountDataUserInterface> $userClass
     * @param array<class-string, array{export: list<string>, erase: list<string>, not_exported: array<string, string>, hidden: list<string>, name: ?string}> $data
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $userClass,
        private array $data,
    ) {
    }

    /**
     * @return array<class-string, list<string>> the relations that make a row the user's own, by entity
     */
    public function exported(): array
    {
        return array_filter(array_map(static fn (array $entity): array => $entity['export'], $this->data));
    }

    /**
     * The user's own row is never among them: that one is the eraser's.
     *
     * @return array<class-string, list<string>> the relations whose rows go when the user does, by entity
     */
    public function erased(): array
    {
        return array_filter(array_map(static fn (array $entity): array => $entity['erase'], $this->data));
    }

    /**
     * @return list<string> the fields and relations of $class that are never exported
     */
    public function hidden(string $class): array
    {
        return $this->data[$class]['hidden'] ?? [];
    }

    /** What the export calls the rows of $class. */
    public function name(string $class): string
    {
        return $this->data[$class]['name'] ?? lcfirst(substr((string) strrchr('\\'.$class, '\\'), 1));
    }

    /**
     * Every relation to the user in the app's entities.
     *
     * @return list<array{class: class-string, relation: string, exported: bool, erased: bool, reason: ?string}>
     */
    public function relations(): array
    {
        $relations = [];
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            // Has no rows of its own; its relations are checked on the entities that extend it.
            if ($metadata->isMappedSuperclass) {
                continue;
            }
            foreach ($metadata->getAssociationMappings() as $name => $mapping) {
                if (!$mapping->isOwningSide() || isset($mapping->inherited) || !$this->isUser($mapping->targetEntity)) {
                    continue;
                }

                $class = $metadata->getName();
                $relations[] = [
                    'class' => $class,
                    'relation' => $name,
                    'exported' => \in_array($name, $this->data[$class]['export'] ?? [], true),
                    'erased' => \in_array($name, $this->data[$class]['erase'] ?? [], true),
                    'reason' => $this->data[$class]['not_exported'][$name] ?? null,
                ];
            }
        }

        return $relations;
    }

    /**
     * @return list<string> what is undecided, contradictory or misspelled; [] when all is well
     */
    public function problems(): array
    {
        $problems = [];
        $known = [];
        foreach ($this->relations() as $relation) {
            $name = $relation['class'].'::$'.$relation['relation'];
            $known[$name] = true;
            if ($relation['exported'] && null !== $relation['reason']) {
                $problems[] = $name.' is both under "export" and under "not_exported".';
            } elseif (!$relation['exported'] && null === $relation['reason']) {
                $problems[] = $name.' refers to the user: add it to "export", or to "not_exported" with the reason.';
            }
        }

        $names = [];
        foreach ($this->data as $class => $entity) {
            $metadata = $this->metadata($class);
            if (null === $metadata) {
                $problems[] = $class.' is not an entity.';
                continue;
            }
            foreach (array_unique([...$entity['export'], ...$entity['erase'], ...array_keys($entity['not_exported'])]) as $relation) {
                if (!isset($known[$class.'::$'.$relation])) {
                    $problems[] = $class.'::$'.$relation.' is not a relation to the user.';
                }
            }
            foreach ($entity['hidden'] as $field) {
                if (!$metadata->hasField($field) && !$metadata->hasAssociation($field)) {
                    $problems[] = $class.'::$'.$field.' is under "hidden", but does not exist.';
                }
            }
            if ([] !== $entity['export']) {
                $name = $this->name($class);
                if (isset($names[$name])) {
                    $problems[] = \sprintf('%s and %s are both exported as "%s": give one a "name".', $names[$name], $class, $name);
                }
                $names[$name] = $class;
            }
        }

        return $problems;
    }

    /**
     * @return ClassMetadata<object>|null
     */
    private function metadata(string $class): ?ClassMetadata
    {
        if (!class_exists($class) || $this->entityManager->getMetadataFactory()->isTransient($class)) {
            return null;
        }

        return $this->entityManager->getClassMetadata($class);
    }

    private function isUser(string $class): bool
    {
        return is_a($this->userClass, $class, true) || is_a($class, $this->userClass, true);
    }
}
