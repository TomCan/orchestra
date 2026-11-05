# Example code plugin

A code plugin is a Composer package whose bundle extends `App\Plugin\AbstractCodePlugin`. Every class under the
bundle's folder is registered as a service, and implementing one of Orchestra's extension ports is all it takes to
contribute (see the list in `app/src/Plugin/AbstractCodePlugin.php`).

This one contributes:

- `EchoRunner`, a harness (`App\Runner\AgentRunner`) that answers with the prompt it received;
- `ExamplePresetProvider`, a connection preset (`App\Inference\PresetProvider`).

## Try it

```bash
cd app
composer config repositories.example path ../plugins/example
composer require orchestra/example-plugin:@dev
```

Then enable the bundle in `app/config/bundles.php`:

```php
Orchestra\ExamplePlugin\ExamplePlugin::class => ['all' => true],
```

`bin/console plugin:list` shows it under "Code plugins", the Echo harness appears when hiring an agent, and the vLLM
preset on the new-connection page.

To write your own, copy this folder, change the namespace and `composer.json` name, and add classes.
