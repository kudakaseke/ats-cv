<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Services\SiteDiscovery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\AcceptHeader;

class HomeController extends Controller
{
    public function __invoke(Request $request, SiteDiscovery $site): Response
    {
        $accept = AcceptHeader::fromString($request->header('Accept'));
        $markdown = $accept->get('text/markdown; charset=UTF-8');
        $html = $accept->get('text/html; charset=UTF-8');

        $response = strtolower($markdown?->getValue() ?? '') === 'text/markdown'
            && $markdown->getQuality() > 0
            && $markdown->getQuality() >= ($html?->getQuality() ?? 0)
            ? response($site->markdown(), 200, ['Content-Type' => 'text/markdown; charset=UTF-8'])
            : response()->view('welcome');

        $response->setVary('Accept', false);
        $response->headers->set('Link', $site->linkHeader());
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function pricing(): View
    {
        return view('pricing', ['plans' => SubscriptionPlan::where('is_active', true)->orderBy('price_cents')->get()]);
    }
}
