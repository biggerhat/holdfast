/**
 * Holdfast has one look, dark: the pages and the shared button styles are drawn for it (a light theme left the account
 * pages with white-on-white buttons). The class is set in app.blade.php too, so nothing flashes before this runs.
 */
export function initializeTheme() {
    document.documentElement.classList.add('dark');
    localStorage.removeItem('appearance');
}
