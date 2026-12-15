<script setup lang="ts">
import type { Pocket } from "./types"
import { computed, ref } from "vue"
import { useFormat } from "@/format"
import PocketRow from "./PocketRow.vue"
import TourSteps, { type TourStep } from "@/Components/Tour/TourSteps.vue"

/**
 * How Dispersión works, on an example: fixed numbers that already add up
 * the way the server computes them.
 */

const { toCurrency } = useFormat()

const pockets: Pocket[] = [
    { id: "ana", name: "Ana", balance: 8000, share: 0.8 },
    { id: "beto", name: "Beto", balance: 2000, share: 0.2 },
]

// $10,300 marked as saved, $300 taken from the pockets and not put back
const SAVED = 10300
const OWED = 300

const steps: TourStep[] = [
    {
        label: "Apartados",
        title: "Anotas lo que tiene cada apartado",
        text: "Lo copias de tu banco y lo actualizas cuando cambie. Con eso, cada apartado paga la parte del total que tiene.",
    },
    {
        label: "¿Cuadra?",
        title: "Revisas que cuadre",
        text: "Tus apartados deberían tener lo que marcaste como guardado, menos lo que ya pagaste del corte y lo que sacaste y aún no repones. Si sobra o falta, algo no se anotó.",
    },
    {
        label: "Repartir",
        title: "Repartes el pago",
        text: "Para pagar las tarjetas, cada apartado saca su parte. Empieza con lo que te falta pagar y puedes cambiar el monto.",
    },
]

const current = ref(0)
const total = computed(() => pockets.reduce((sum, p) => sum + Number(p.balance), 0))
</script>

<template>
    <TourSteps v-model="current" :steps="steps">
        <ul class="card is-list">
            <PocketRow
                v-for="pocket in pockets"
                :key="pocket.id"
                :pocket="pocket"
                readonly
            />
        </ul>

        <dl v-if="current === 1" class="card is-compact grid grid-cols-2 gap-4">
            <div>
                <dt class="text-note text-muted">En apartados</dt>
                <dd class="text-large">{{ toCurrency(total) }}</dd>
            </div>
            <div>
                <dt class="text-note text-muted">Deberían tener</dt>
                <dd class="text-large">{{ toCurrency(SAVED - OWED) }}</dd>
            </div>
            <div class="col-span-2">
                <dt class="sr-only">Diferencia</dt>
                <dd class="text-small text-success">Cuadra con lo guardado.</dd>
            </div>
        </dl>

        <div v-if="current === 2" class="card is-compact space-y-3">
            <p class="font-medium">Repartir {{ toCurrency(6183) }}</p>
            <ul class="space-y-1 text-small">
                <li class="flex justify-between gap-3">
                    <span>Ana saca</span>
                    <span class="font-semibold">{{ toCurrency(4946.4) }}</span>
                </li>
                <li class="flex justify-between gap-3">
                    <span>Beto saca</span>
                    <span class="font-semibold">{{ toCurrency(1236.6) }}</span>
                </li>
            </ul>
        </div>
    </TourSteps>
</template>
