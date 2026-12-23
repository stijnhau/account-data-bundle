<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\AccountDataBundle\DataMap;
use Stijnhau\AccountDataBundle\Deletion\AccountDeletion;
use Stijnhau\AccountDataBundle\Export\AccountDataDownload;
use Stijnhau\AccountDataBundle\Export\AccountDataExporter;
use Stijnhau\AccountDataBundle\StijnhauAccountDataBundle;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Contact;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Message;
use Stijnhau\AccountDataBundle\Tests\App\Entity\Team;
use Stijnhau\AccountDataBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const array CONFIG = [
        'user_class' => User::class,
        'eraser' => TestEraser::class,
        'grace_period' => '14 days',
        'filename' => 'test-data',
        'limiter' => 'data_export',
        'data' => [
            User::class => [
                'hidden' => ['password'],
                'not_exported' => ['referredBy' => 'in their own row'],
            ],
            Message::class => [
                'name' => 'messages',
                'export' => ['sender', 'recipient'],
                'erase' => ['recipient'],
                'hidden' => ['spamScore', 'removedBy'],
                'not_exported' => ['removedBy' => 'staff'],
            ],
            Contact::class => [
                'export' => ['owner'],
                'erase' => ['owner', 'target'],
                'not_exported' => ['target' => 'the other user\'s business'],
            ],
            Team::class => ['export' => ['members']],
        ],
    ];

    /**
     * @param array<string, mixed> $config on top of CONFIG
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly array $config = [])
    {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new StijnhauAccountDataBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_account_data_bundle_tests/cache/'.md5(serialize($this->config));
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_account_data_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'messenger' => ['buses' => ['messenger.bus.default' => null]],
            'rate_limiter' => ['data_export' => ['policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 hour', 'lock_factory' => null]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => [
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore',
                'mappings' => ['TestApp' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Entity',
                    'prefix' => 'Stijnhau\AccountDataBundle\Tests\App\Entity',
                ]],
            ],
        ]);
        $config = array_replace(self::CONFIG, $this->config);
        $container->extension('stijnhau_account_data', $config);

        $services = $container->services();
        $services->defaults()->autoconfigure();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
        $services->set(TestEraser::class)->public();
        $services->set(TestProvider::class);
        // The bundle's services are private and unused here, so they'd be removed.
        foreach ([DataMap::class, AccountDataExporter::class, AccountDataDownload::class, ...(null === $config['eraser'] ? [] : [AccountDeletion::class])] as $service) {
            $services->alias('test.'.$service, $service)->public();
        }
    }
}
