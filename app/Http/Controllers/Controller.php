<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function adminListUrl(string $route, array $parameters = []): string
    {
        $index = route($route, $parameters);
        $previous = explode('#', url()->previous(), 2)[0];

        return explode('?', $previous, 2)[0] === $index ? $previous : $index;
    }
}
