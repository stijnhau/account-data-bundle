<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\AccountDataBundle\Tests\App\Entity\User;
use Stijnhau\AccountDataBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

abstract class BundleTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(config: $options['config'] ?? []);
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function boot(array $config = []): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['config' => $config]);
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class): object
    {
        return self::getContainer()->get('test.'.$class);
    }

    protected function user(string $name): User
    {
        $this->em->persist($user = new User($name));
        $this->em->flush();

        return $user;
    }
}
