<script setup>
import AuthCardLayout from '@/Layouts/AuthCardLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

// Segundo paso del login para metodo_auth=password (auth-prompt.md Fase 3)
// -- la contraseña ya se validó (ver AuthenticatedSessionController), acá
// solo falta el código TOTP (o un código de recuperación de un solo uso)
// para que Auth::login() pase de verdad.
defineProps({ diasConfianza: { type: Number, default: 30 } });

// Navegador de confianza (2026-12-04): marcado por omisión; en una
// computadora compartida hay que desmarcarlo.
const form = useForm({ codigo: '', confiar: true });

const submit = () => {
    form.post(route('2fa.verificar'), {
        onFinish: () => form.reset('codigo'),
    });
};
</script>

<template>
    <AuthCardLayout>
        <Head title="Verificación en dos pasos" />

        <h1 class="auth-title">Verificación en dos pasos</h1>

        <p class="auth-status">Ingresa el código de tu app de autenticación, o un código de recuperación si perdiste acceso a ella.</p>

        <form class="auth-form" @submit.prevent="submit">
            <div class="auth-field">
                <label for="codigo" class="auth-label">Código</label>
                <input
                    id="codigo"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    class="auth-input"
                    v-model="form.codigo"
                    required
                    autofocus
                />
                <p v-if="form.errors.codigo" class="auth-input-error">{{ form.errors.codigo }}</p>
            </div>

            <label class="auth-checkbox-label">
                <input type="checkbox" v-model="form.confiar" />
                No pedir el código en este navegador por {{ diasConfianza }} días
            </label>
            <p class="auth-nota">Desmárcalo si es una computadora compartida. Puedes quitar la confianza cuando quieras desde Editar perfil.</p>

            <button type="submit" class="auth-btn-secondary" :disabled="form.processing">
                Verificar
            </button>
        </form>
    </AuthCardLayout>
</template>

<style scoped>
.auth-nota {
    margin: -6px 0 0;
    font-size: 0.75rem;
    line-height: 1.45;
    color: var(--text-muted);
}
</style>
