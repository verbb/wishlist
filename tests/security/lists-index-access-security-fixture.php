<?php
// Run with WISHLIST_TEST_VENDOR pointing to an installed Craft vendor directory. No site or database is used.
namespace {
    $vendor = getenv('WISHLIST_TEST_VENDOR');
    if (!$vendor || !is_file($vendor . '/autoload.php')) {
        throw new RuntimeException('Set WISHLIST_TEST_VENDOR to an installed Craft vendor directory.');
    }
    require $vendor . '/autoload.php';
    require_once $vendor . '/yiisoft/yii2/Yii.php';
    class Craft extends \Yii {}
}
namespace craft\web {
    // Keep Craft's own access rules, without booting an application.
    abstract class Controller
    {
        public mixed $request = null;
        public function requireCpRequest(): void
        {
            if (!$this->request->getIsCpRequest()) {
                throw new \yii\web\BadRequestHttpException('Request must be a control panel request');
            }
        }
        public function requirePermission(string $permissionName): void
        {
            if (!in_array($permissionName, $GLOBALS['permissions'], true)) {
                throw new \yii\web\ForbiddenHttpException('User is not authorized to perform this action.');
            }
        }
        public function renderTemplate(string $template, array $variables = []): \yii\web\Response
        {
            $GLOBALS['rendered'][] = $template;

            return (new \ReflectionClass(\yii\web\Response::class))->newInstanceWithoutConstructor();
        }
    }
}
namespace verbb\wishlist\elements {
    class ListElement
    {
        public static function find(): self { return new self(); }
        public function __call($name, $arguments): self { return $this; }
        public function exists(): bool { return true; }
    }
}
namespace verbb\wishlist {
    class Wishlist { public static mixed $plugin; }
}
namespace {
    use verbb\wishlist\Wishlist;
    use verbb\wishlist\controllers\ListsController;
    use yii\web\HttpException;

    $root = dirname(__DIR__, 2);
    require $root . '/src/controllers/BaseController.php';
    require $root . '/src/controllers/ListsController.php';

    $lists = new class {
        public int $purges = 0;
        public function purgeInactiveLists(): void { $this->purges++; }
    };
    Wishlist::$plugin = new class($lists) {
        public function __construct(private object $lists) {}
        public function getLists(): object { return $this->lists; }
    };

    $cases = [
        // [description, control panel request, permissions, expected status]
        ['member on the site', false, [], 400],
        ['Wishlist user on the site', false, ['accessPlugin-wishlist'], 400],
        ['control panel user without Wishlist', true, ['accessCp'], 403],
        ['control panel user with Wishlist', true, ['accessCp', 'accessPlugin-wishlist'], 200],
    ];

    foreach ($cases as [$description, $isCp, $permissions, $expected]) {
        $GLOBALS['permissions'] = $permissions;
        $GLOBALS['rendered'] = [];
        $lists->purges = 0;
        $controller = (new ReflectionClass(ListsController::class))->newInstanceWithoutConstructor();
        $controller->request = new class($isCp) {
            public function __construct(private bool $isCp) {}
            public function getIsCpRequest(): bool { return $this->isCp; }
        };

        try {
            $controller->actionIndex();
            $status = 200;
        } catch (HttpException $e) {
            $status = $e->statusCode;
        }

        $allowed = $expected === 200;

        if ($status !== $expected || $lists->purges !== ($allowed ? 1 : 0) || $GLOBALS['rendered'] !== ($allowed ? ['wishlist/lists/index'] : [])) {
            throw new RuntimeException("$description: expected $expected, got $status with {$lists->purges} purges.");
        }

        echo "PASS: $description\n";
    }

    echo 'Completed ' . count($cases) . " access cases.\n";
}
