<?php

namespace Wexample\SymfonyRemoteWikimedia\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Wexample\SymfonyRemote\Helper\ClientOptionsConfigHelper;
use Wexample\SymfonyRemoteWikimedia\Service\CommonsClient;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('wexample_symfony_remote_wikimedia');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('user_agent')
                    ->defaultValue('wexample-symfony-remote-wikimedia/1.0')
                    ->info('Who asks: Wikimedia turns away anonymous clients. Name the app.')
                ->end()
                ->arrayNode('commons')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('api_url')->defaultValue(CommonsClient::DEFAULT_API_URL)->end()
                    ->end()
                    ->append(ClientOptionsConfigHelper::createNode(timeout: 60, retries: 2, retryDelay: 5))
                ->end()
            ->end();

        return $treeBuilder;
    }
}
