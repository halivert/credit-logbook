<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { computed } from "vue"
import ApplicationLogo from "@/Components/ApplicationLogo.vue"
import LegalLinks from "@/Components/LegalLinks.vue"

type Plan = "Free" | "Pro" | "Lifetime" | "Founder"

const props = defineProps<{
    freeCardLimit: number
    /** Mexican pesos, IVA included */
    pro: { monthly: number; yearly: number }
    /** Founder price and seats left while there are any; then the regular price */
    lifetime: {
        price: number
        founder: boolean
        seats: number
        seatsLeft: number | null
    }
    /** The code, AGPL-3.0-or-later */
    sourceUrl: string
    /** null for guests */
    currentPlan: Plan | null
    /** Bought Lifetime at the founder price */
    lifetimeFounder: boolean
}>()

const pesos = new Intl.NumberFormat("es-MX", {
    style: "currency",
    currency: "MXN",
    maximumFractionDigits: 0,
})

/** Paying the year against twelve months */
const yearlySaving = computed(() =>
    Math.round((1 - props.pro.yearly / (props.pro.monthly * 12)) * 100),
)

const plans = computed(() => [
    {
        id: "Free",
        name: "Gratis",
        badge: null,
        price: pesos.format(0),
        period: "siempre",
        note: null,
        points: [
            `Editas hasta ${props.freeCardLimit} tarjetas`,
            "Todas las funciones",
        ],
    },
    {
        id: "Pro",
        name: "Pro",
        badge: null,
        price: pesos.format(props.pro.monthly),
        period: "al mes",
        note: `o ${pesos.format(props.pro.yearly)} al año: ahorras ${yearlySaving.value}%`,
        points: ["Tarjetas sin límite", "Todas las funciones"],
    },
    {
        id: "Lifetime",
        name: props.lifetime.founder ? "Lifetime fundador" : "Pago único",
        badge: props.lifetime.founder ? "Fundador" : null,
        price: pesos.format(props.lifetime.price),
        period: "un solo pago",
        note: props.lifetime.seatsLeft
            ? `Solo los primeros ${props.lifetime.seats}: quedan ${props.lifetime.seatsLeft} de ${props.lifetime.seats}`
            : null,
        points: [
            "Tarjetas sin límite, de por vida",
            "Todo lo que tiene Tarjetero hoy y lo que se agregue",
            "Sin pagos mensuales",
        ],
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
                    pagar para no generar intereses, conciliación y apartados.
                    Solo cambia cuántas tarjetas puedes editar.
                </p>
            </header>

            <p
                v-if="currentPlan === 'Founder'"
                class="reading notice is-success text-small"
            >
                Probaste Tarjetero durante la beta: es gratis para ti y sin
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
                        <p v-if="plan.badge" class="mt-1 text-note text-success">
                            {{ plan.badge }}
                        </p>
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
                        Tu plan{{
                            plan.id === "Lifetime" && lifetimeFounder
                                ? " · fundador"
                                : ""
                        }}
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

            <section class="reading card is-compact space-y-3">
                <h2 class="section-label text-body">Hospédalo tú</h2>
                <p>
                    Tarjetero es código abierto con versión hospedada. El código
                    completo está en
                    <a :href="sourceUrl" class="link" rel="noopener">GitHub</a>
                    con licencia AGPL-3.0-or-later: puedes hospedarlo por tu
                    cuenta gratis.
                </p>
            </section>

            <p class="reading text-small text-muted">
                Precios en pesos mexicanos, IVA incluido. “De por vida” es
                mientras exista el servicio (ver los
                <Link :href="route('terms')" class="link"
                    >términos de uso</Link
                >). Tarjetero no se conecta a tu banco ni hace pagos.
            </p>
        </main>

        <footer class="mt-auto pt-10">
            <LegalLinks />
        </footer>
    </div>
</template>
