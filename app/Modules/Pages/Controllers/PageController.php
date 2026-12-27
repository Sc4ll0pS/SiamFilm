<?php

declare(strict_types=1);

namespace App\Modules\Pages\Controllers;

use App\Core\Controller;
use App\Core\Request;

/**
 * HTTP controller for informational policy and support pages (Terms of Service, Support/FAQ).
 */
final class PageController extends Controller
{
    public function terms(Request $request): void
    {
        $this->render('Pages/terms', [
            'pageTitle' => t('terms.title'),
            'sections'  => t_list('terms.sections'),
        ]);
    }

    public function support(Request $request): void
    {
        $this->render('Pages/support', [
            'pageTitle' => t('support.title'),
            'faqs'      => t_list('support.faqs'),
        ]);
    }
}
