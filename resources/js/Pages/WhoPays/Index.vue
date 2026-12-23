<script setup lang="ts">
import type { Money } from "@/types"
import type {
    PersonOwed,
    SavingCharge,
    ShareRow,
} from "@/Components/Savings/types"
import { Head } from "@inertiajs/vue3"
import { useFormat } from "@/format"
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue"
import ChargeRow from "@/Components/Savings/ChargeRow.vue"

defineProps<{
    /** Each name with what they still owe, from the start of each purchase */
    people: PersonOwed[]
    /** Paid in full, latest first: they can still be unticked */
    paid: ShareRow[]
    /** The part with no name of what Guardado still has to save */
    unassigned: Money
    /** What marking a payment also saved in Guardado */
    status?: string | null
}>()

const { toCurrency } = useFormat()

function urlOf(share: ShareRow): string {
    if (share.kind === "charge") return route("savings.update", share.id)

    return share.kind === "replenishment"
        ? route("replenishments.update", share.id)
        : route("purchase-shares.update", share.id)
}

// Someone's part is marked like a charge: paid all of it or part
function asCharge(share: ShareRow): SavingCharge {
    return {
        purchase_id: share.id,
        closing_date: share.closing_date ?? share.date,
        date: share.date,
        concept: share.concept,
        kind: "purchase",
        amount: share.amount,
        saved: share.paid,
        card_name: share.card_name ?? undefined,
        read_only: share.read_only,
    }
}
</script>

<template>
    <Head title="Quién paga" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-large sm:text-title text-ink">Quién paga</h2>
        </template>

        <div class="py-6 sm:py-12">
            <div class="max-w-3xl mx-auto px-4 sm:px-6 space-y-4">
                <p class="reading text-small text-muted">
                    Lo que falta de cada parte de las compras y de lo que
                    sacaste de tus apartados para alguien. Márcalo conforme te
                    paguen; si solo pagaron una parte, usa "Parcial". Si una
                    sola persona paga toda la compra, marcarla aquí o en
                    Guardado es lo mismo; a meses, le toca cada mensualidad
                    conforme llega. Si son varias, lo que pagan también se
                    guarda en compras de un solo pago. Se asigna al registrar
                    o editar una compra, o al agregar lo que sacaste.
                </p>

                <p
                    v-if="status"
                    class="card is-compact text-small text-success"
                    role="status"
                >
                    {{ status }}
                </p>

                <!-- The default: no balance of its own, what's left to save -->
                <div class="card is-compact flex items-center justify-between gap-3">
                    <span class="min-w-0">
                        <span class="block font-medium">Sin asignar</span>
                        <span class="block text-note text-muted">
                            Lo que falta guardar sin nombre
                        </span>
                    </span>
                    <span class="text-large shrink-0">
                        {{ toCurrency(unassigned) }}
                    </span>
                </div>

                <details
                    v-for="person in people"
                    :key="person.name"
                    class="space-y-2"
                >
                    <summary
                        class="card is-compact flex items-center justify-between gap-3 cursor-pointer"
                    >
                        <span class="truncate font-medium">{{ person.name }}</span>
                        <span class="text-large shrink-0">
                            {{ toCurrency(person.owed) }}
                        </span>
                    </summary>
                    <ul class="card is-list">
                        <ChargeRow
                            v-for="share in person.shares"
                            :key="`${share.id}-${share.closing_date}`"
                            :charge="asCharge(share)"
                            :url="urlOf(share)"
                            payment
                        />
                    </ul>
                </details>

                <p
                    v-if="!people.length"
                    class="card is-empty text-center text-small text-muted"
                >
                    Nadie más debe nada. Para repartir una compra, usa
                    "Asignar quién paga" al registrarla o editarla.
                </p>

                <details v-if="paid.length" class="space-y-2">
                    <summary class="section-label text-small px-1">
                        Ya pagado ({{ paid.length }})
                    </summary>
                    <p class="text-note text-muted px-1">
                        Si marcaste algo por error, desmárcalo y vuelve a
                        contar.
                    </p>
                    <ul class="card is-list">
                        <ChargeRow
                            v-for="share in paid"
                            :key="`${share.id}-${share.closing_date}`"
                            :charge="{ ...asCharge(share), concept: `${share.name} · ${share.concept}` }"
                            :url="urlOf(share)"
                            payment
                        />
                    </ul>
                </details>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
