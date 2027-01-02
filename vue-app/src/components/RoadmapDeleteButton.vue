<template>
  <!-- Two-step delete: the first click arms it, a second within 5 seconds deletes. -->
  <button
    type="button"
    @click.stop="onClick"
    :title="confirming ? i18n.confirm_delete : (i18n.delete || 'Delete')"
    :aria-label="confirming ? (i18n.confirm_delete_label || 'Confirm delete') : (i18n.delete || 'Delete')"
  >
    <span v-if="confirming">{{ i18n.confirm_delete_label || 'Confirm delete' }}</span>
    <slot v-else><span aria-hidden="true">🗑️</span> {{ i18n.delete || 'Delete' }}</slot>
  </button>
</template>

<script setup>
import { ref, inject, onBeforeUnmount } from 'vue'

const emit = defineEmits(['delete'])
const i18n = inject('$roadmapConfig', {})?.i18n || {}

const confirming = ref(false)
let timer = null
const onClick = () => {
  clearTimeout(timer)
  if (confirming.value) {
    confirming.value = false
    emit('delete')
    return
  }
  confirming.value = true
  timer = setTimeout(() => { confirming.value = false }, 5000)
}
onBeforeUnmount(() => clearTimeout(timer))
</script>
