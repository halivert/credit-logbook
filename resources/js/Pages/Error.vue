<script setup lang="ts">
import { Head, Link, usePage } from "@inertiajs/vue3"
import { computed } from "vue"
import ApplicationLogo from "@/Components/ApplicationLogo.vue"

const props = defineProps<{
    status: 403 | 404 | 419 | 429 | 500 | 503
    /** A refusal written for people, like a plan's limit */
    message: string | null
}>()

const texts = {
    403: {
        title: "No puedes hacer esto",
        text: "No tienes permiso para ver o cambiar esto.",
    },
    404: {
        title: "Esta página no existe",
        text: "Puede que el enlace esté mal o que lo que buscabas ya se haya borrado.",
    },
    419: {
        title: "La página expiró",
        text: "Pasó mucho tiempo sin actividad. Vuelve a cargar la página e inténtalo otra vez.",
    },
    429: {
        title: "Demasiados intentos",
        text: "Espera un momento antes de volver a intentarlo.",
    },
    500: {
        title: "Algo salió mal",
        text: "Fue un error nuestro, no tuyo. Inténtalo de nuevo en un momento.",
    },
    503: {
        title: "En mantenimiento",
        text: "Tarjetero vuelve en unos minutos.",
    },
}

const content = computed(() => texts[props.status] ?? texts[500])

// Signed in, home is the cards. A URL that matches no route fails before
// the session starts: there are no shared props, and the welcome page
// already shows the way to the cards.
const home = computed(() =>
    usePage().props.auth?.user ? route("credit-cards.index") : "/",
)
</script>

<template>
    <Head :title="content.title" />

    <div class="min-h-screen flex flex-col bg-page px-4">
        <main
            class="flex flex-1 flex-col items-center justify-center gap-6 py-16 text-center"
        >
            <ApplicationLogo class="size-24 fill-current text-ink" />

            <p class="text-display text-muted" aria-hidden="true">
                {{ status }}
            </p>

            <div class="reading max-w-md space-y-2">
                <h1 class="text-title">{{ content.title }}</h1>
                <p class="text-muted">{{ message ?? content.text }}</p>
            </div>

            <Link :href="home" class="btn is-primary">Volver al inicio</Link>

            <p
                class="section-label blink text-body"
                aria-hidden="true"
            >
                Game over
            </p>
        </main>
    </div>
</template>
