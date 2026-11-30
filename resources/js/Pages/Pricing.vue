<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { computed } from "vue"
import ApplicationLogo from "@/Components/ApplicationLogo.vue"
import LegalLinks from "@/Components/LegalLinks.vue"

type Plan = "Free" | "Pro" | "Lifetime" | "Founder"

const props = defineProps<{
    freeCardLimit: number
    /** Mexican pesos, IVA included */
    prices: { pro_monthly: number; pro_yearly: number; lifetime: number }
    lifetimeSeatsLeft: number
    /** null for guests */
    currentPlan: Plan | null
}>()

const pesos = new Intl.NumberFormat("es-MX", {
    style: "currency",
    currency: "MXN",
    maximumFractionDigits: 0,
})

const monthsFree = computed(() =>
    Math.round(12 - props.prices.pro_yearly / props.prices.pro_monthly),
)

const plans = computed(() => [
    {
        id: "Free",
        name: "Gratis",
        price: pesos.format(0),
        period: "siempre",
        note: null,
        points: [
            `Hasta ${props.freeCardLimit} tarjetas`,
            "Todas las funciones",
        ],
    },
    {
        id: "Pro",
        name: "Pro",
        price: pesos.format(props.prices.pro_monthly),
        period: "al mes",
        note: `o ${pesos.format(props.prices.pro_yearly)} al año: ${monthsFree.value} meses gratis`,
        points: ["Tarjetas ilimitadas", "Todas las funciones"],
    },
    {
        id: "Lifetime",
        name: "De por vida",
        price: pesos.format(props.prices.lifetime),
        period: "un solo pago",
        note: props.lifetimeSeatsLeft
            ? `Solo para los primeros: quedan ${props.lifetimeSeatsLeft}`
            : "Agotado",
        points: ["Pro mientras Tarjetero exista", "Sin pagos mensuales"],
    },
])
</script>

<template>
    <Head title="Precios" />

    <div class="min-h-screen flex flex-col bg-page px-4 py-10 sm:py-16">
        <main class="w-full max-w-5xl mx-auto space-y-8">
            <Link href="/" class="inline-block">
                <ApplicationLogo class="size-16 fill-current text-ink" />
                <span class="sr-only">Inicio</span>
            </Link>

            <header class="reading space-y-2">
                <h1 class="text-title">Precios</h1>
                <p class="text-muted">
                    Todos los planes tienen todo: compras a meses, pagos, cuánto
                    pagar para no generar intereses y conciliación. Solo cambia
                    cuántas tarjetas llevas.
                </p>
            </header>

            <p
                v-if="currentPlan === 'Founder'"
                class="reading notice is-success text-small"
            >
                Eres de los fundadores: Tarjetero es gratis para ti y sin
                límite de tarjetas, como te prometimos.
            </p>

            <ul class="grid gap-4 sm:grid-cols-3">
                <li
                    v-for="plan in plans"
                    :key="plan.id"
                    class="card is-compact flex flex-col gap-4"
                >
                    <header>
                        <h2 class="section-label text-body">{{ plan.name }}</h2>
                        <p class="mt-2">
                            <span class="text-title">{{ plan.price }}</span>
                            <span class="text-small text-muted">
                                {{ plan.period }}</span
                            >
                        </p>
                        <p v-if="plan.note" class="mt-1 text-note text-muted">
                            {{ plan.note }}
                        </p>
                    </header>

                    <ul class="list-disc pl-6 space-y-1 text-small">
                        <li v-for="point in plan.points" :key="point">
                            {{ point }}
                        </li>
                    </ul>

                    <p
                        v-if="currentPlan === plan.id"
                        class="mt-auto text-note text-success"
                    >
                        Tu plan
                    </p>
                    <p
                        v-else-if="plan.id !== 'Free'"
                        class="mt-auto text-note text-muted"
                    >
                        Muy pronto
                    </p>
                </li>
            </ul>

            <section class="reading card is-compact space-y-3">
                <h2 class="section-label text-body">Si dejas de pagar</h2>
                <p>
                    No pierdes nada. Vuelves al plan gratis: tus
                    {{ freeCardLimit }} tarjetas más antiguas siguen igual y las
                    demás quedan de solo lectura, para verlas o borrarlas.
                </p>
            </section>

            <p class="reading text-small text-muted">
                Precios en pesos mexicanos, IVA incluido. Tarjetero no se
                conecta a tu banco ni hace pagos.
            </p>
        </main>

        <footer class="mt-auto pt-10">
            <LegalLinks />
        </footer>
    </div>
</template>
