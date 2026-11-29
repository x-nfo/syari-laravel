<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Article;
use App\Models\User;

class ArticlePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ArticlesView);
    }

    public function view(User $user, Article $article): bool
    {
        return $user->hasPermission(PermissionName::ArticlesView);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionName::ArticlesCreate);
    }

    public function update(User $user, Article $article): bool
    {
        return $user->hasPermission(PermissionName::ArticlesUpdate);
    }

    public function delete(User $user, Article $article): bool
    {
        return $user->hasPermission(PermissionName::ArticlesDelete);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::ArticlesDelete);
    }
}
