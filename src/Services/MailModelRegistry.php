<?php

declare(strict_types=1);

namespace Nvl\MailNotifications\Services;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Nvl\MailNotifications\Models\MailNotification;
use Nvl\MailNotifications\Models\ScheduledMailMessage;
use Nvl\Support\Models\ConfiguredModelResolver;
use Nvl\Support\OwnerRegistry;
use ReflectionMethod;

/** Resolves the configured mail roots on their shared native delivery storage.
 * @api
 */
final class MailModelRegistry
{
    /** @var class-string<MailNotification>|null */
    private ?string $notificationDefinition = null;

    /** @var class-string<ScheduledMailMessage>|null */
    private ?string $scheduledDefinition = null;

    private bool $notificationValidated = false;

    private bool $scheduledValidated = false;

    public function __construct(
        private readonly Repository $configuration,
        private readonly OwnerRegistry $identities,
    ) {}

    /** Freeze both roots before package queries run.
     * @internal
     */
    public function prepare(): void
    {
        $this->prepareNotification();
        $this->prepareScheduled();
    }

    /**
     * Return the frozen configured tracked-notification root after validating its required storage contract.
     *
     * @return class-string<MailNotification>
     */
    public function notificationClass(): string
    {
        $class = $this->prepareNotification();
        if (! $this->notificationValidated) {
            self::assertCapabilities(new $class, new MailNotification);
            $this->notificationValidated = true;
        }

        return $class;
    }

    /**
     * Return the frozen configured scheduled-intent root after validating its required storage contract.
     *
     * @return class-string<ScheduledMailMessage>
     */
    public function scheduledClass(): string
    {
        $class = $this->prepareScheduled();
        if (! $this->scheduledValidated) {
            self::assertCapabilities(new $class, new ScheduledMailMessage);
            $this->scheduledValidated = true;
        }

        return $class;
    }

    /**
     * Create a configured tracked-notification instance without persisting or granting read authority.
     *
     * @internal
     */
    public static function notification(): MailNotification
    {
        $class = Container::getInstance()->make(self::class)->notificationClass();

        return new $class;
    }

    /**
     * Create a configured scheduled-intent instance without persisting or granting read authority.
     *
     * @internal
     */
    public static function scheduled(): ScheduledMailMessage
    {
        $class = Container::getInstance()->make(self::class)->scheduledClass();

        return new $class;
    }

    /**
     * Build a query on the configured tracked root; callers still apply their operation's authority predicates.
     *
     * @internal
     *
     * @return Builder<MailNotification>
     */
    public static function notificationsQuery(): Builder
    {
        return self::notification()->newQuery();
    }

    /**
     * Build a query on the configured scheduled root; callers still apply their operation's authority predicates.
     *
     * @internal
     *
     * @return Builder<ScheduledMailMessage>
     */
    public static function scheduledQuery(): Builder
    {
        return self::scheduled()->newQuery();
    }

    /** @return class-string<MailNotification> */
    private function prepareNotification(): string
    {
        if ($this->notificationDefinition !== null) {
            return $this->notificationDefinition;
        }
        $configured = $this->configuration->get('nvl-mail-notifications.models.notification', MailNotification::class);
        if (! is_string($configured)) {
            throw new InvalidArgumentException('MailNotification model configuration must name a concrete MailNotification subclass.');
        }
        $class = (new ConfiguredModelResolver)->resolve($configured, MailNotification::class);
        self::assertHooks($class, MailNotification::class);
        $this->identities->registerReplacement('mail.notifications', MailNotification::class, $class);

        return $this->notificationDefinition = $class;
    }

    /** @return class-string<ScheduledMailMessage> */
    private function prepareScheduled(): string
    {
        if ($this->scheduledDefinition !== null) {
            return $this->scheduledDefinition;
        }
        $configured = $this->configuration->get('nvl-mail-notifications.models.scheduled_message', ScheduledMailMessage::class);
        if (! is_string($configured)) {
            throw new InvalidArgumentException('ScheduledMailMessage model configuration must name a concrete ScheduledMailMessage subclass.');
        }
        $class = (new ConfiguredModelResolver)->resolve($configured, ScheduledMailMessage::class);
        self::assertHooks($class, ScheduledMailMessage::class);
        $this->identities->registerReplacement('mail.scheduled', ScheduledMailMessage::class, $class);

        return $this->scheduledDefinition = $class;
    }

    /**
     * @param  class-string<Model>  $class
     * @param  class-string<Model>  $base
     */
    private static function assertHooks(string $class, string $base): void
    {
        foreach (['freshTimestamp', 'getDateFormat'] as $method) {
            if ((new ReflectionMethod($class, $method))->getDeclaringClass()->getName()
                !== (new ReflectionMethod($base, $method))->getDeclaringClass()->getName()) {
                throw new InvalidArgumentException('Configured mail models must retain native UTC hooks.');
            }
        }
    }

    private static function assertCapabilities(Model $model, Model $base): void
    {
        foreach ($base->getCasts() as $attribute => $cast) {
            if (($model->getCasts()[$attribute] ?? null) !== $cast) {
                throw new InvalidArgumentException('Configured models must retain required package casts.');
            }
        }
        foreach (['save', 'delete', 'increment', 'decrement', 'incrementQuietly', 'decrementQuietly', 'incrementOrDecrement', 'incrementEach', 'decrementEach', 'incrementEachQuietly', 'decrementEachQuietly', 'incrementOrDecrementEach', 'newQueryForRestoration', 'newQuery', 'newModelQuery', 'registerGlobalScopes', 'newEloquentBuilder', 'newInstance', 'newFromBuilder', 'getConnection'] as $method) {
            if ((new ReflectionMethod($model, $method))->getDeclaringClass()->getName()
                !== (new ReflectionMethod($base, $method))->getDeclaringClass()->getName()) {
                throw new InvalidArgumentException('Configured models must retain canonical query and persistence hooks.');
            }
        }
        if ($model->getKeyName() !== $base->getKeyName() || $model->getKeyType() !== 'string' || $model->getIncrementing()) {
            throw new InvalidArgumentException('Configured models must retain native UUID identity.');
        }
        if ($model->getConnection() !== $base->getConnection() || $model->getTable() !== $base->getTable()
            || $model->getDateFormat() !== $base->getDateFormat()) {
            throw new InvalidArgumentException('Configured mail roots must share the package storage and timestamp format with fixed delivery records.');
        }
    }
}
