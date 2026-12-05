<?php

namespace Formfeed\Breadcrumbs\Http\Middleware;

use Closure;

use Illuminate\View\View;
use Illuminate\Http\Request;

use Symfony\Component\HttpFoundation\Response;

use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

use Laravel\Nova\Nova;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Http\Requests\ResourceDetailRequest;

use Formfeed\Breadcrumbs\Breadcrumbs;

class InterceptBreadcrumbs {

    public function handle(Request $request, Closure $next) {

        if (array_key_exists("uses", $request->route()->action) && $request->route()->action['uses'] instanceof Closure) {
            return $next($request);
        }

        $routeController = $request->route()->getController();

        if ( $this->isPageController($routeController) && Nova::breadcrumbsEnabled()) {
            $request = NovaRequest::createFrom($request);
            $response = $next($request);

            if (!$response->isSuccessful()) {
                return $response;
            }

            if ($response->original instanceof View) {
                $responseData = $response->original->getData();
                $responsePage = $responseData['page'];
            }
            else {
                $responsePage = $response->original;
            }

            if (is_null($responsePage) || !is_array($responsePage) || !isset($responsePage['component'])) {
                return $response;
            }

            $responsePage['props'] ??= [];
            $responsePage['props']['breadcrumbs'] = $this->getBreadcrumbs($request);

            return $this->withStatusAndHeadersOf(
                $response,
                Inertia::render($responsePage['component'], $responsePage['props'])->toResponse($request)
            );
        } else {
            return $next($request);
        }
    }

    protected function withStatusAndHeadersOf(Response $original, Response $rendered) {
        $rendered->setStatusCode($original->getStatusCode());

        foreach ($original->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            if (!in_array(strtolower($name), ["content-type", "content-length"])) {
                $rendered->headers->set($name, $values);
            }
        }

        foreach ($original->headers->getCookies() as $cookie) {
            $rendered->headers->setCookie($cookie);
        }

        return $rendered;
    }

    protected function getBreadcrumbs(NovaRequest $request) {
        $breadcrumbs = Breadcrumbs::make(null)->build($request);
        return $breadcrumbs;
    }

    protected function isPageController($controller) {
        if ($controller === null) {
            return false;
        }

        return ((new \ReflectionClass($controller))?->getNamespaceName() ?? false) === "Laravel\Nova\Http\Controllers\Pages";
    }
}
