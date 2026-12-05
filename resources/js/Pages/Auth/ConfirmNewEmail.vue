<script setup lang="ts">
import GuestLayout from "@/Layouts/GuestLayout.vue"
import PrimaryButton from "@/Components/PrimaryButton.vue"
import { Head, useForm } from "@inertiajs/vue3"

const props = defineProps<{
    /** The signed link itself: the button posts to it */
    action: string
    email: string
}>()

const form = useForm({})
</script>

<template>
    <GuestLayout>
        <Head title="Confirma tu correo nuevo" />

        <h1 class="text-title">Confirma tu correo nuevo</h1>
        <p class="mt-1 mb-4 text-small text-muted">
            Desde ahora entrarás con <strong>{{ props.email }}</strong>, y los
            avisos y los enlaces para recuperar tu contraseña llegarán ahí. Si
            no pediste este cambio, cierra esta página.
        </p>

        <form @submit.prevent="form.post(props.action)">
            <PrimaryButton
                class="w-full justify-center"
                :disabled="form.processing"
                >Confirmar correo</PrimaryButton
            >
        </form>
    </GuestLayout>
</template>
