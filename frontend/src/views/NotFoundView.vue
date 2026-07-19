<template>
  <div class="auth-layout">
    <div class="auth-bg-glow auth-bg-glow-1"></div>
    <div class="auth-bg-glow auth-bg-glow-2"></div>

    <div class="auth-card animate-fade-in" style="text-align:center;">
      <div
        style="width:72px; height:72px; border-radius:20px; background:var(--danger-bg); display:flex; align-items:center; justify-content:center; margin:0 auto 20px;"
      >
        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="2">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
      </div>
      <h1 style="font-size:1.4rem; font-weight:700; color:var(--text-heading); margin-bottom:8px;">Page not found</h1>
      <p class="text-muted" style="margin-bottom:24px; font-size:14px;">The page you're looking for doesn't exist or was moved.</p>
      <router-link to="/dashboard" class="btn btn-primary" style="display:inline-flex;">
        Back to Dashboard
      </router-link>
    </div>
  </div>
</template>

<script setup lang="ts">
// 404 page — no logic needed
</script>
