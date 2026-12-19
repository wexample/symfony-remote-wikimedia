<?php

namespace Wexample\SymfonyRemoteWikimedia\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyHelpers\DependencyInjection\AbstractWexampleSymfonyExtension;
use Wexample\SymfonyRemote\Helper\ClientOptionsConfigHelper;
use Wexample\SymfonyRemoteWikimedia\Service\CommonsClient;

class WexampleSymfonyRemoteWikimediaExtension extends AbstractWexampleSymfonyExtension
{
    public function load(
        array $configs,
        ContainerBuilder $container
    ): void {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $container->setParameter('wexample_symfony_remote_wikimedia.user_agent', $config['user_agent']);
        $container->setParameter('wexample_symfony_remote_wikimedia.commons.api_url', $config['commons']['api_url']);

        $this->loadConfig(
            __DIR__,
            $container
        );

        $container->getDefinition(CommonsClient::class)
            ->setArgument('$options', ClientOptionsConfigHelper::createDefinition($config['commons']['options']));
    }
}
