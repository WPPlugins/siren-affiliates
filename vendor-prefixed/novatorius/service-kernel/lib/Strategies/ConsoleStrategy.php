<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Strategies;

use Siren\Vendor\PHPNomad\Console\Exceptions\ConsoleException;
use Siren\Vendor\PHPNomad\Console\Interfaces\Command;
use Siren\Vendor\PHPNomad\Console\Interfaces\ConsoleStrategy as ConsoleStrategyInterface;
use Siren\Vendor\PHPNomad\Console\Interfaces\HasDetailedHelp;
use Siren\Vendor\PHPNomad\Console\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Console\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Console\Interfaces\OutputStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;
use Siren\Vendor\Novatorius\Kernel\Console\Input;

class ConsoleStrategy implements ConsoleStrategyInterface
{
    protected array $commands = [];
    protected string $usagePrefix = 'php saas/bin/cli.php';

    public function setUsagePrefix(string $prefix): void
    {
        $this->usagePrefix = $prefix;
    }

    public function registerCommand(callable $commandGetter): void
    {
        $this->commands[] = $commandGetter;
    }

    public function getCommands(): array
    {
        return $this->commands;
    }

    public function dispatch(array $argv, OutputStrategy $output): int
    {
        $commandName = $argv[1] ?? null;

        if ($commandName === null || $commandName === 'help' || $commandName === '--help') {
            $this->listCommands($output);
            return 0;
        }

        foreach ($this->commands as $commandGetter) {
            /** @var Command $command */
            $command = $commandGetter();
            $parsed = $this->parseSignature($command->getSignature());
            $subCommand = $this->getSubCommandName($parsed['name']);

            if ($subCommand !== $commandName) {
                continue;
            }

            $rawArgs = array_slice($argv, 2);

            if (in_array('--help', $rawArgs, true)) {
                $this->showHelp($command, $parsed, $output);
                return 0;
            }

            $positional = [];
            $options = [];

            foreach ($rawArgs as $arg) {
                if (Str::startsWith($arg, '--')) {
                    $option = Str::trimLeading($arg, '--');
                    if (Str::contains($option, '=')) {
                        [$key, $value] = explode('=', $option, 2);
                        $options[$key] = $value;
                    } else {
                        $options[$option] = true;
                    }
                } else {
                    $positional[] = $arg;
                }
            }

            $params = $this->resolveInputParams($positional, $options, $parsed['definitions']);
            $input = new Input($params);

            try {
                if ($command instanceof HasMiddleware) {
                    foreach ($command->getMiddleware($input) as $middleware) {
                        $middleware->process($input);
                    }
                }

                $exitCode = $command->handle($input);

                if ($command instanceof HasInterceptors) {
                    foreach ($command->getInterceptors($input) as $interceptor) {
                        $interceptor->process($input, $exitCode);
                    }
                }

                return $exitCode;
            } catch (ConsoleException $e) {
                $output->error($e->getMessage());
                return 1;
            }
        }

        $output->error("Unknown command: {$commandName}");
        $this->listCommands($output);
        return 1;
    }

    public function listCommands(OutputStrategy $output): void
    {
        $output->info($this->usagePrefix !== '' ? ucfirst($this->usagePrefix) . ' CLI' : 'CLI');
        $output->newline();
        $output->writeln("Usage: {$this->usagePrefix} <command> [args] [--options]");
        $output->newline();
        $output->info('Available commands:');

        foreach ($this->commands as $commandGetter) {
            /** @var Command $command */
            $command = $commandGetter();
            $parsed = $this->parseSignature($command->getSignature());
            $subCommand = $this->getSubCommandName($parsed['name']);
            $output->writeln("  {$subCommand}  {$command->getDescription()}");
        }
    }

    protected function showHelp(Command $command, array $parsed, OutputStrategy $output): void
    {
        $subCommand = $this->getSubCommandName($parsed['name']);

        $output->info("{$this->usagePrefix} {$subCommand}");
        $output->writeln($command->getDescription());
        $output->newline();

        $args = [];
        $options = [];

        foreach ($parsed['definitions'] as $def) {
            if ($def['isOption']) {
                $options[] = $def;
            } else {
                $args[] = $def;
            }
        }

        // Build usage line
        $usage = "{$this->usagePrefix} {$subCommand}";
        foreach ($args as $arg) {
            $usage .= $arg['required'] ? " <{$arg['name']}>" : " [{$arg['name']}]";
        }
        if (!empty($options)) {
            $usage .= ' [options]';
        }
        $output->writeln("Usage: {$usage}");

        if (!empty($args)) {
            $output->newline();
            $output->info('Arguments:');
            $maxLen = max(array_map(fn($a) => strlen($a['name']), $args));
            foreach ($args as $arg) {
                $name = str_pad($arg['name'], $maxLen);
                $desc = $arg['description'] ?: '';
                $req = $arg['required'] ? ' (required)' : '';
                $output->writeln("  {$name}  {$desc}{$req}");
            }
        }

        if (!empty($options)) {
            $output->newline();
            $output->info('Options:');
            $optNames = array_map(function ($o) {
                $name = '--' . $o['name'];
                if ($o['default'] !== null || !$o['required']) {
                    if ($o['default'] === true || $o['default'] === null) {
                        // Boolean flag or value option with no default
                    } else {
                        $name .= '=' . $o['default'];
                    }
                }
                return $name;
            }, $options);
            $maxLen = max(array_map('strlen', $optNames));
            foreach ($options as $i => $opt) {
                $name = str_pad($optNames[$i], $maxLen);
                $desc = $opt['description'] ?: '';
                $output->writeln("  {$name}  {$desc}");
            }
        }

        if ($command instanceof HasDetailedHelp) {
            $output->newline();
            $output->writeln($command->getDetailedHelp());
        }
    }

    protected function getSubCommandName(string $name): string
    {
        $parts = explode(' ', $name, 2);
        return $parts[1] ?? $parts[0];
    }

    protected function resolveInputParams(array $args, array $options, array $definitions): array
    {
        $params = [];
        $positionalIndex = 0;

        foreach ($definitions as $definition) {
            $name = $definition['name'];

            if ($definition['isOption']) {
                $params[$name] = Arr::get($options, $name, $definition['default']);
            } else {
                $params[$name] = $args[$positionalIndex] ?? $definition['default'];
                $positionalIndex++;
            }
        }

        return $params;
    }

    public function parseSignature(string $signature): array
    {
        preg_match_all('/{([^}]+)}/', $signature, $matches);
        $rawParams = $matches[1];
        $commandName = trim(preg_replace('/{[^}]+}/', '', $signature));

        $definitions = Arr::process($rawParams)
            ->map(function (string $raw) {
                $isOption = Str::startsWith($raw, '--');
                $description = '';
                $default = null;
                $required = true;

                if (Str::contains($raw, ':')) {
                    [$raw, $description] = explode(':', $raw, 2);
                }

                $raw = trim($raw);

                if ($isOption) {
                    $name = Str::trimLeading($raw, '--');

                    if (Str::contains($name, '=')) {
                        [$name, $default] = explode('=', $name, 2);
                        $default = trim($default);
                        if ($default === '') {
                            $default = null;
                            $required = false;
                        } else {
                            $required = false;
                        }
                    }

                    return [
                        'name' => $name,
                        'isOption' => true,
                        'required' => $required,
                        'default' => $default,
                        'description' => $description,
                    ];
                }

                $name = Str::trimTrailing($raw, '?');
                $optional = Str::endsWith($raw, '?');
                $required = !$optional;

                return [
                    'name' => $name,
                    'isOption' => false,
                    'required' => $required,
                    'default' => null,
                    'description' => $description,
                ];
            })
            ->toArray();

        return [
            'name' => $commandName,
            'definitions' => $definitions,
        ];
    }
}
