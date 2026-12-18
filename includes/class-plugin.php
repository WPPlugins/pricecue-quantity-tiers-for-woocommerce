<?php

declare(strict_types=1);

namespace PriceCue\QuantityTiers;

defined('ABSPATH') || exit;

final class Plugin
{
    private static ?self $instance = null;

    private bool $initialized = false;

    private Rule_Repository $rules;

    private Tier_Resolver $resolver;

    private Pricing $pricing;

    public static function instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;
        $this->rules       = new Rule_Repository();
        $this->resolver    = new Tier_Resolver();
        $this->pricing     = new Pricing();

        $admin    = new Rule_Admin($this->rules);
        $frontend = new Frontend($this->rules, $this->pricing);
        $cart     = new Cart($this->rules, $this->resolver, $this->pricing);
        $orders   = new Orders($cart);

        $this->rules->register_hooks();
        $admin->register_hooks();
        $frontend->register_hooks();
        $cart->register_hooks();
        $orders->register_hooks();
        (new Variable_Offers($this->rules, $this->resolver))->register_hooks();
    }
}
