export function isActivePath(currentPath: string, prefix: string): boolean {
    return currentPath === prefix || currentPath.startsWith(prefix.endsWith('/') ? prefix : `${prefix}/`);
}
