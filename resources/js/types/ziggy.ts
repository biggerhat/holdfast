export {};

type RouteParam = string | number | boolean | Record<string, unknown> | unknown[];
/** What route() with no arguments returns: the router, which can tell which named route is current. */
interface Router {
    current(name?: string, params?: RouteParam): boolean | string | undefined;
}

declare global {
    function route(): Router;
    function route(name: string, params?: RouteParam, absolute?: boolean): string;
}

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        route: typeof route;
    }
}
