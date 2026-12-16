<?php

declare(strict_types=1);

namespace Pollora\ContentAbilities\Domain\Model;

/**
 * The categories the content abilities are filed under.
 *
 * Category slugs are global to the install, so these short keys are namespaced
 * by the exposure policy when they are registered.
 */
enum AbilityCategory: string
{
    /** Posts, pages and any other post type. */
    case Content = 'content';

    /** Categories, tags and custom taxonomy terms. */
    case Taxonomy = 'taxonomy';

    /** Attachments and the media library. */
    case Media = 'media';

    /** Navigation menus and their items. */
    case Navigation = 'navigation';

    /** User accounts. */
    case Users = 'users';

    /** Site-wide information and options. */
    case Site = 'site';
}
