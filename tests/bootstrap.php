<?php

$autoloadPaths = array_filter([
    getenv('HEALTH_TEST_AUTOLOAD') ?: null,
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../../vendor/autoload.php',
]);

foreach ($autoloadPaths as $autoloadPath) {
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
        break;
    }
}

spl_autoload_register(static function (string $class): void {
    foreach (['ControleOnline\\Tests\\' => __DIR__ . '/', 'ControleOnline\\' => __DIR__ . '/../src/'] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }

            return;
        }
    }
});

// Standalone CI run: people/users packages are provided by api-community at runtime.
if (!class_exists('ControleOnline\\Entity\\People')) {
    eval(<<<'PHP'
namespace ControleOnline\Entity {
    class People
    {
        public function __construct(private ?int $id = null) {}

        public function getId(): ?int
        {
            return $this->id;
        }
    }

    class User
    {
        public function __construct(private ?People $people = null) {}

        public function getPeople(): People
        {
            return $this->people;
        }
    }
}
PHP);
}

// Same for the catalog of operations, provided by controleonline/common.
if (!interface_exists('ControleOnline\\Service\\ApiCatalog\\ApiCatalogContributorInterface')) {
    eval('namespace ControleOnline\Service\ApiCatalog; interface ApiCatalogContributorInterface { public function endpoints(): array; }');
}

if (!class_exists('ControleOnline\\Entity\\PeopleSchedule')) {
    eval('namespace ControleOnline\Entity; class PeopleSchedule { public function __construct(private string $context = "") {} public function getContext(): string { return $this->context; } public function setContext(string $context): self { $this->context = $context; return $this; } }');
}
