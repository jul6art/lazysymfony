<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\AclBundle;

use Jul6Art\AclBundle\Contract\PermissionCatalogInterface;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * "Can this person do that?", answered by the voters of the application.
 */
final readonly class AccessPanel implements PanelInterface
{
    private const array COLUMNS = ['User', 'Permission', 'Allowed'];

    /**
     * @param UserProviderInterface<UserInterface> $users
     */
    public function __construct(
        private PermissionCatalogInterface $permissions,
        private UserProviderInterface $users,
        private AccessDecisionManagerInterface $access,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'access';
    }

    #[\Override]
    public function title(): string
    {
        return 'Access';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        // As it was typed: an identifier may depend on the case.
        $identifier = explode(' ', trim($query->search), 2)[0];
        if ('' === $identifier) {
            return new PanelResult(self::COLUMNS, [], notice: 'Press / and type the identifier of a user, then words of a permission.');
        }

        try {
            $user = $this->users->loadUserByIdentifier($identifier);
        } catch (UserNotFoundException) {
            return new PanelResult(self::COLUMNS, [], notice: \sprintf('No user is identified by "%s".', $identifier));
        }

        $token = new UsernamePasswordToken($user, 'lazysymfony', array_values($user->getRoles()));

        return PanelResult::of($query, self::COLUMNS, array_map(function (string $permission) use ($token, $identifier): Row {
            $allowed = $this->access->decide($token, [$permission]);

            return new Row($permission, [$identifier, $permission, $allowed ? 'yes' : 'no'], tone: $allowed ? Tone::Good : Tone::Muted);
        }, $this->permissions->all()), 'Without a subject: a rule about one object may still say otherwise.');
    }

    #[\Override]
    public function actions(): array
    {
        return [];
    }
}
