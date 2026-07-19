<template>
  <div class="auth-layout">
    <!-- Ambient glows -->
    <div class="auth-bg-glow auth-bg-glow-1"></div>
    <div class="auth-bg-glow auth-bg-glow-2"></div>

    <div class="auth-card animate-fade-in">
      <!-- Logo -->
      <div class="auth-logo">
        <div class="auth-logo-icon">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
            <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="white"/>
          </svg>
        </div>
        <span class="auth-logo-text">SocialLink</span>
      </div>

      <h1 class="auth-form-title">Welcome back</h1>
      <p class="auth-form-sub">Sign in to your account to continue</p>

      <!-- Error alert -->
      <div v-if="error" class="alert alert-error mb-16" style="animation: slideUp 0.2s ease;">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        {{ error }}
      </div>

      <form class="auth-form" @submit.prevent="submit" id="login-form">
        <div class="form-group">
          <label class="form-label" for="login-email">Email address</label>
          <input
            id="login-email"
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
          <label class="form-label" for="login-password">
            Password
            <span style="float:right; font-weight:400; color: var(--accent-light); font-size:12px;">Forgot password?</span>
          </label>
          <div style="position:relative;">
            <input
              id="login-password"
              v-model="form.password"
              :type="showPw ? 'text' : 'password'"
              class="form-input"
              :class="{ 'has-error': fieldErrors.password }"
              placeholder="••••••••"
              autocomplete="current-password"
              required
              style="padding-right: 42px;"
            />
            <button
              type="button"
              @click="showPw = !showPw"
              style="position:absolute; right:12px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; color: var(--text-muted); padding:0; display:flex;"
            >
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <template v-if="showPw">
                  <path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94"/>
                  <path d="M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/>
                  <line x1="1" y1="1" x2="23" y2="23"/>
                </template>
                <template v-else>
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                  <circle cx="12" cy="12" r="3"/>
                </template>
              </svg>
            </button>
          </div>
          <span v-if="fieldErrors.password" class="form-error">{{ fieldErrors.password[0] }}</span>
        </div>

        <button
          id="login-submit"
          type="submit"
          class="btn btn-primary btn-lg w-full"
          :disabled="loading"
          style="margin-top:4px; justify-content:center;"
        >
          <span v-if="loading" class="spinner" style="width:16px;height:16px;"></span>
          <span>{{ loading ? 'Signing in…' : 'Sign in' }}</span>
        </button>
      </form>

      <div class="divider-text" style="margin-top: 24px;">
        Don't have an account?
        <router-link to="/register" style="font-weight:600; color: var(--accent-light);">Create one</router-link>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'

const router = useRouter()
const { login, loading, error, fieldErrors } = useAuth()

const showPw = ref(false)
const form = ref({ email: '', password: '' })

async function submit() {
  const result = await login(form.value)
  if (result) router.push('/dashboard')
}
</script>
