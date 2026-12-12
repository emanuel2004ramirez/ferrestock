<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $db = $app['db']->connection();
        $memory = $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:';
        $isolated = in_array($db->getDriverName(), ['mysql', 'mariadb'], true)
            && str_ends_with($db->getDatabaseName(), '_test');

        if (! $app->environment('testing') || ! ($memory || $isolated)) {
            throw new LogicException('Ejecuta las pruebas en SQLite en memoria o en una base InnoDB de pruebas terminada en _test.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
