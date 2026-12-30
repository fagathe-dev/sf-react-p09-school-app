<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Fuseau unique de l'application : toutes les dates (chronos, verrous 24 h, planning) en heure de Paris. */
    public const string TIMEZONE = 'Europe/Paris';

    public function boot(): void
    {
        date_default_timezone_set(self::TIMEZONE);
        parent::boot();
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
