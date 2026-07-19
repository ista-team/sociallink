<template>
  <div class="auth-layout">
    <div class="auth-bg-glow auth-bg-glow-1"></div>
    <div class="auth-bg-glow auth-bg-glow-2"></div>

    <div class="auth-card animate-fade-in">
      <div class="auth-logo">
        <div class="auth-logo-icon">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
            <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="white"/>
          </svg>
        </div>
        <span class="auth-logo-text">SocialLink</span>
      </div>

      <h1 class="auth-form-title">Create your account</h1>
      <p class="auth-form-sub">Start managing your social presence</p>

      <div v-if="error" class="alert alert-error mb-16">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        {{ error }}
      </div>

      <form class="auth-form" @submit.prevent="submit" id="register-form">
        <div class="form-group">
          <label class="form-label" for="reg-name">Full name</label>
          <input
            id="reg-name"
            v-model="form.name"
            type="text"
            class="form-input"
            :class="{ 'has-error': fieldErrors.name }"
            placeholder="Jane Doe"
            autocomplete="name"
            required
          />
          <span v-if="fieldErrors.name" class="form-error">{{ fieldErrors.name[0] }}</span>
        </div>

        <div class="form-group">
          <label class="form-label" for="reg-email">Email address</label>
          <input
            id="reg-email"
            v-model="form.email"
            type="email"
            class="form-input"
            :class="{ 'has-error': fieldErrors.email }"
            placeholder="you@example.com"
            autocomplete="email"
            required
          />
          <span v-if="fieldErrors.email" class="form-error">{{ fieldErrors.email[0] }}</span>
        </div>

        <div class="form-group">
          <label class="form-label" for="reg-password">Password</label>
          <input
            id="reg-password"
            v-model="form.password"
            type="password"
            class="form-input"
            :class="{ 'has-error': fieldErrors.password }"
            placeholder="Min. 8 characters"
            autocomplete="new-password"
            required
          />
          <span v-if="fieldErrors.password" class="form-error">{{ fieldErrors.password[0] }}</span>
        </div>

        <div class="form-group">
          <label class="form-label" for="reg-confirm">Confirm password</label>
          <input
            id="reg-confirm"
            v-model="form.password_confirmation"
            type="password"
            class="form-input"
            placeholder="Repeat your password"
            autocomplete="new-password"
            required
          />
        </div>

        <button
          id="register-submit"
          type="submit"
          class="btn btn-primary btn-lg w-full"
          :disabled="loading"
          style="margin-top:4px; justify-content:center;"
        >
          <span v-if="loading" class="spinner" style="width:16px;height:16px;"></span>
          <span>{{ loading ? 'Creating account…' : 'Create account' }}</span>
        </button>
      </form>

      <div class="divider-text" style="margin-top: 24px;">
        Already have an account?
        <router-link to="/login" style="font-weight:600; color: var(--accent-light);">Sign in</router-link>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'

const router = useRouter()
const { register, loading, error, fieldErrors } = useAuth()

const form = ref({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
})

async function submit() {
  const result = await register(form.value)
  if (result) router.push('/dashboard')
}
</script>
