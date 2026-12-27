# SiamFilm Developer Guide

## 1. Coding Conventions
- **PHP 8.2+**, `declare(strict_types=1);` in every PHP class and bootstrap file.
- **PSR-12** formatting, PascalCase class names matching filenames, camelCase methods/variables, and `App\...` namespaces autoloaded by `App\Core\Autoloader`.
- **Security rules:**
  - Always use PDO prepared statements in Models.
  - Always escape output in Views with `e()`.
  - Always validate `Csrf::requireValid()` on every `POST` controller action.
  - Enforce authentication (`SessionAuth::requireLogin()`) and roles (`SessionAuth::requireRole(...)`) in Controllers before invoking Services.
  - Never trust client-submitted prices, totals, or seat statuses.
  - Use `t('key')` for all user-facing strings (add keys to both `lang/th.php` and `lang/en.php`).

## 2. Adding a New Module

Create a folder under `app/Modules/<ModuleName>/` with the layers you need:

```text
app/Modules/Reviews/
├── Controllers/ReviewController.php
├── Models/ReviewModel.php
├── Services/ReviewService.php
└── Views/index.php
```

### Step 1: Create a Model
Inject `PDO` via constructor and encapsulate SQL queries:
```php
<?php
declare(strict_types=1);

namespace App\Modules\Reviews\Models;

use PDO;

final class ReviewModel
{
    public function __construct(private readonly PDO $pdo) {}

    public function findByMovie(int $movieId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM reviews WHERE movie_id = ?');
        $stmt->execute([$movieId]);
        return $stmt->fetchAll();
    }
}
```

### Step 2: Create a Service
Inject Models (and `PDO` if transactions are needed) to hold business rules:
```php
<?php
declare(strict_types=1);

namespace App\Modules\Reviews\Services;

use App\Modules\Reviews\Models\ReviewModel;

final class ReviewService
{
    public function __construct(private readonly ReviewModel $reviews) {}

    public function listForMovie(int $movieId): array
    {
        return $this->reviews->findByMovie($movieId);
    }
}
```

### Step 3: Create a Controller & View
Extend `App\Core\Controller` and render `ModuleName/view_name`:
```php
<?php
declare(strict_types=1);

namespace App\Modules\Reviews\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Modules\Reviews\Services\ReviewService;

final class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviewService) {}

    public function index(Request $request): void
    {
        $movieId = $request->queryInt('movie_id');
        $this->render('Reviews/index', [
            'pageTitle' => 'Reviews | SiamFilm',
            'reviews'   => $this->reviewService->listForMovie($movieId),
        ]);
    }
}
```

### Step 4: Wire Dependencies in `app/bootstrap.php`
Register singleton factories for the Model, Service, and Controller in `app/bootstrap.php`.

### Step 5: Register Routes in `routes/web.php` or `routes/api.php`
```php
$router->add('GET', 'reviews', [ReviewController::class, 'index']);
```
The front controller (`public/router.php`) automatically exposes it under `/th/reviews` and `/en/reviews`.

## 3. Running Tests

1. Ensure local XAMPP MySQL is running with the `siamfilm` database imported (`schema.sql` + `seed.sql`, or migrations `001`–`003`).
2. Run PHP syntax check across all PHP files:
   ```powershell
   Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
   ```
3. Run the automated end-to-end regression suite (spins up a temporary server on port `8095`, runs all security, bilingual, booking, coupon, hall, and scanner tests, and cleans up test rows):
   ```powershell
   & C:\xampp\php\php.exe tests/run_regression.php
   ```
