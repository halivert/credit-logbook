<script setup lang="ts">
import { computed, useId } from "vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import SecondaryButton from "@/Components/SecondaryButton.vue"

/**
 * The steps of a tour: a menu to jump to any, the current one explained,
 * and Anterior / Siguiente. What each step shows goes in the slot, next to
 * it (below on narrow screens).
 */

export type TourStep = {
    /** Short, for the menu */
    label: string
    title: string
    text: string
}

const props = defineProps<{
    steps: TourStep[]
}>()

const current = defineModel<number>({ default: 0 })

const id = useId()
const step = computed(() => props.steps[current.value])
const isLast = computed(() => current.value === props.steps.length - 1)

function next() {
    current.value = isLast.value ? 0 : current.value + 1
}
</script>

<template>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2 lg:items-start">
        <div class="card is-compact space-y-5">
            <div
                class="card has-title is-compact"
                role="radiogroup"
                :aria-labelledby="`${id}-title`"
            >
                <p :id="`${id}-title`" class="card-title">Paso</p>

                <div class="flex flex-col gap-3">
                    <label
                        v-for="(s, index) in steps"
                        :key="s.label"
                        class="text-large"
                    >
                        <input
                            v-model="current"
                            type="radio"
                            class="choice"
                            :name="id"
                            :value="index"
                        />
                        <span>{{ s.label }}</span>
                    </label>
                </div>
            </div>

            <div class="reading" aria-live="polite">
                <h3 class="text-large">{{ current + 1 }}. {{ step.title }}</h3>
                <p class="mt-1 text-body text-muted">{{ step.text }}</p>
            </div>

            <div class="actions">
                <SecondaryButton :disabled="current === 0" @click="current--">
                    Anterior
                </SecondaryButton>
                <PrimaryButton type="button" @click="next">
                    {{ isLast ? "Otra vez" : "Siguiente" }}
                </PrimaryButton>
            </div>
        </div>

        <div class="space-y-6">
            <slot :index="current" />
        </div>
    </div>
</template>
