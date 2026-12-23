<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle;

use Stijnhau\AccountDataBundle\Command\CheckCommand;
use Stijnhau\AccountDataBundle\Deletion\AccountDeletion;
use Stijnhau\AccountDataBundle\Export\AccountDataDownload;
use Stijnhau\AccountDataBundle\Export\AccountDataExporter;
use Stijnhau\AccountDataBundle\Export\AccountDataProviderInterface;
use Stijnhau\AccountDataBundle\Export\RowFilterInterface;
use Stijnhau\AccountDataBundle\Messenger\EraseDueAccounts;
use Stijnhau\AccountDataBundle\Messenger\EraseDueAccountsHandler;
use Stijnhau\AccountDataBundle\Model\GracePeriodUserInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\MessageBusInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * stijnhau_account_data:
 *     user_class: App\Entity\User          # implements AccountDataUserInterface
 *     eraser: App\Account\PlayerEraser     # extends AccountEraser; without it there is only the export
 *     grace_period: 14 days                # null: request() erases straight away
 *     filename: my-app-data                # the download is my-app-data-2026-01-31.json
 *     limiter: data_export                 # a framework.rate_limiter, null for no limit
 *     data:                                # what holds user data, see DataMap
 *         App\Entity\Message:
 *             export: [sender, recipient]
 *             erase: [sender]
 *             not_exported: { reportedBy: "someone else's report" }
 *             hidden: [internalNote]
 *             name: messages
 */
final class StijnhauAccountDataBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_account_data';

    public function configure(DefinitionConfigurator $definition): void
    {
        $isPeriod = static function (?string $value): bool {
            if (null === $value) {
                return true;
            }
            try {
                $now = new \DateTimeImmutable();

                return $now->modify('-'.$value) < $now;
            } catch (\DateMalformedStringException) {
                return false;
            }
        };

        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('eraser')->defaultNull()->end()
                ->scalarNode('grace_period')->defaultNull()
                    ->validate()->ifFalse($isPeriod)->thenInvalid('%s is not a period such as "14 days".')->end()
                ->end()
                ->scalarNode('filename')->defaultValue('account-data')->cannotBeEmpty()->end()
                ->scalarNode('limiter')->defaultNull()->end()
                ->arrayNode('data')
                    ->useAttributeAsKey('class')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->children()
                            ->arrayNode('export')->scalarPrototype()->end()->end()
                            ->arrayNode('erase')->scalarPrototype()->end()->end()
                            ->arrayNode('not_exported')
                                ->useAttributeAsKey('relation')
                                ->normalizeKeys(false)
                                ->scalarPrototype()->cannotBeEmpty()->end()
                            ->end()
                            ->arrayNode('hidden')->scalarPrototype()->end()->end()
                            ->scalarNode('name')->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array{user_class: class-string, eraser: ?string, grace_period: ?string, filename: string, limiter: ?string, data: array<class-string, array{export: list<string>, erase: list<string>, not_exported: array<string, string>, hidden: list<string>, name: ?string}>} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (null !== $config['grace_period'] && !is_subclass_of($config['user_class'], GracePeriodUserInterface::class)) {
            throw new InvalidArgumentException(\sprintf('A grace_period needs "%s" to implement "%s".', $config['user_class'], GracePeriodUserInterface::class));
        }

        $builder->registerForAutoconfiguration(AccountDataProviderInterface::class)->addTag('stijnhau_account_data.provider');
        $builder->registerForAutoconfiguration(RowFilterInterface::class)->addTag('stijnhau_account_data.row_filter');

        $services = $container->services();
        $services->set(DataMap::class)
            ->args([service('doctrine.orm.entity_manager'), $config['user_class'], $config['data']]);
        $services->set(CheckCommand::class)
            ->args([service(DataMap::class)])
            ->tag('console.command');

        $services->set(AccountDataExporter::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(DataMap::class),
                service('clock'),
                tagged_iterator('stijnhau_account_data.provider'),
                tagged_iterator('stijnhau_account_data.row_filter'),
            ]);
        $services->set(AccountDataDownload::class)
            ->args([
                service(AccountDataExporter::class),
                service('clock'),
                $config['filename'],
                null === $config['limiter'] ? null : service('limiter.'.$config['limiter']),
            ]);

        if (null === $config['eraser']) {
            return;
        }

        $services->set(AccountDeletion::class)
            ->args([
                service('doctrine'),
                service('doctrine.orm.entity_manager'),
                service(DataMap::class),
                service($config['eraser']),
                service('clock'),
                service('logger')->nullOnInvalid(),
                $config['user_class'],
                $config['grace_period'],
            ])
            ->tag('monolog.logger', ['channel' => 'account_data']);

        if (null !== $config['grace_period'] && interface_exists(MessageBusInterface::class)) {
            $services->set(EraseDueAccountsHandler::class)
                ->args([service(AccountDeletion::class)])
                ->tag('messenger.message_handler', ['handles' => EraseDueAccounts::class]);
        }
    }
}
