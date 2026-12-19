import { structureArt, trapArt } from '@/lib/art';

/**
 * The picture for something a defender builds in a Siege: a Post wears its owner's Champion (`post-<id>`, then the plain Post), a Mine is the
 * trap render, everything else is its own kind. Undefined when there is no render, so the caller draws its fallback.
 */
export const siegeArt = (kind: string, champion?: string | null): string | undefined => {
    if (kind === 'mine') return trapArt('mine');
    if (kind === 'post' && champion) return structureArt(`post-${champion}`) ?? structureArt('post');

    return structureArt(kind);
};
