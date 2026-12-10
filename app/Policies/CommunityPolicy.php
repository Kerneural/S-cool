<?php

namespace App\Policies;

use App\Models\Community;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CommunityPolicy
{
    /**
     * Covers are discovery metadata; this does not authorize community content.
     */
    public function viewCover(User $user, Community $community): Response
    {
        return $community->isActive() ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can view the community.
     */
    public function view(User $user, Community $community): Response
    {
        return $community->isActive() && ($community->isCreator($user)
            || $community->memberships()->where('user_id', $user->id)->effective()->exists())
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can create communities.
     */
    public function create(User $user): bool
    {
        $mode = config('scool.deployment_mode', 'general');

        if ($mode === 'expert') {
            return $user->isDeploymentOwner();
        }

        if ($mode === 'general') {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can update the community.
     */
    public function update(User $user, Community $community): Response
    {
        return $community->isActive() && $community->isCreator($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can view community analytics and financial metrics.
     * Regular members and unauthorized users receive 403 Forbidden.
     */
    public function viewAnalytics(User $user, Community $community): Response
    {
        return $community->isActive() && $community->isCreator($user)
            ? Response::allow()
            : Response::deny(__('You are not authorized to view analytics for this community.'));
    }

    /**
     * Hard deletion is not supported; archiving needs a separate state action.
     */
    public function delete(User $user, Community $community): bool
    {
        return false;
    }
}
