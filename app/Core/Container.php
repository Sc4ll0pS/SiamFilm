<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Lightweight Dependency Injection Container.
 * Registers singleton factories for PDO, Models, Services, and Controllers.
 */
final class Container
{
    /** @var array<string, callable(self): object> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    /**
     * @param callable(self): object $factory
     */
    public function singleton(string $id, callable $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function make(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (!isset($this->bindings[$id])) {
            throw new RuntimeException("No container binding registered for {$id}");
        }

        $instance = ($this->bindings[$id])($this);
        $this->instances[$id] = $instance;
        return $instance;
    }

    public function pdo(): PDO
    {
        /** @var PDO $pdo */
        $pdo = $this->make(PDO::class);
        return $pdo;
    }
}
