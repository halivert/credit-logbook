import { route as ziggyRoute } from "ziggy-js"
import { PageProps as AppPageProps } from "./"

declare global {
    var route: typeof ziggyRoute
    var Ziggy: Parameters<typeof ziggyRoute>[3]
}

declare module "vue" {
    interface ComponentCustomProperties {
        route: typeof ziggyRoute
    }
}

declare module "@inertiajs/core" {
    export interface InertiaConfig {
        sharedPageProps: AppPageProps
    }
}
