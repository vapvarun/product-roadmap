<template>
  <div class="roadmap-modal" @click.self="$emit('close')">
    <div class="roadmap-modal-dialog" ref="dialogRef" role="dialog" aria-modal="true" :aria-labelledby="titleId" tabindex="-1">
      <div class="roadmap-modal-header">
        <h3 :id="titleId">{{ i18n.suggest || `Suggest ${i18n.item_singular || 'Feature'}` }}</h3>
        <button @click="$emit('close')" class="roadmap-btn roadmap-btn-icon" :aria-label="i18n.close || 'Close'">×</button>
      </div>
      
      <div class="roadmap-modal-body">
        <form @submit.prevent="handleSubmit">
          <!-- Honeypot: hidden from real users, catches bots. Not display:none
               (some bots skip that); positioned off-screen instead. -->
          <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;">
            <label>Website<input v-model="form.website" type="text" tabindex="-1" autocomplete="off"></label>
          </div>
          <div class="roadmap-form-group">
            <label class="roadmap-form-label" :for="`${titleId}-title`">{{ i18n.item_singular || 'Feature' }} {{ i18n.title || 'Title' }}</label>
            <input :id="`${titleId}-title`" 
              v-model="form.title"
              type="text"
              class="roadmap-form-control"
              required
              :placeholder="i18n.brief_title || 'Brief title for your feature idea'"
            >
          </div>
          
          <div class="roadmap-form-group">
            <label class="roadmap-form-label" :for="`${titleId}-description`">{{ i18n.description || 'Description' }}</label>
            <textarea :id="`${titleId}-description`"
              v-model="form.description"
              class="roadmap-form-control"
              rows="6"
              required
              :placeholder="i18n.describe_detail || 'Describe your feature idea in detail...'"
            ></textarea>
          </div>
          
          <!-- Guest fields for Pro version - ONLY for non-logged-in users -->
          <template v-if="isGuest && isPro && guestSuggestionsEnabled">
            <div class="roadmap-form-group">
              <label class="roadmap-form-label" :for="`${titleId}-guest_name`">{{ i18n.your_name || 'Your Name' }}</label>
              <input :id="`${titleId}-guest_name`"
                v-model="form.guest_name"
                type="text"
                class="roadmap-form-control"
                required
                :placeholder="i18n.enter_name || 'Enter your name'"
              >
            </div>

            <div class="roadmap-form-group">
              <label class="roadmap-form-label" :for="`${titleId}-guest_email`">{{ i18n.your_email || 'Your Email' }}</label>
              <input :id="`${titleId}-guest_email`"
                v-model="form.guest_email"
                type="email"
                class="roadmap-form-control"
                required
                :placeholder="i18n.enter_email || 'Enter your email address'"
              >
            </div>
          </template>

          <div class="roadmap-form-group">
            <label class="roadmap-form-label" :for="`${titleId}-category`">{{ i18n.category || 'Category' }} ({{ i18n.optional || 'Optional' }})</label>
            <select :id="`${titleId}-category`" v-model="form.category" class="roadmap-form-control">
              <option value="">{{ i18n.select_category || 'Select a category' }}</option>
              <option 
                v-for="category in categories"
                :key="category.id"
                :value="category.slug"
              >
                {{ category.name }}
              </option>
            </select>
          </div>
          
          <div class="roadmap-form-group">
            <label class="roadmap-form-label" :for="`${titleId}-priority`">{{ i18n.priority || 'Priority' }} ({{ i18n.optional || 'Optional' }})</label>
            <select :id="`${titleId}-priority`" v-model="form.priority" class="roadmap-form-control">
              <option value="">{{ i18n.select_priority || 'Select priority' }}</option>
              <option value="low">{{ i18n.low || 'Low' }} - {{ i18n.priority_low_hint || 'Nice to have' }}</option>
              <option value="medium">{{ i18n.medium || 'Medium' }} - {{ i18n.priority_medium_hint || 'Important' }}</option>
              <option value="high">{{ i18n.high || 'High' }} - {{ i18n.priority_high_hint || 'Very important' }}</option>
              <option value="critical">{{ i18n.critical || 'Critical' }} - {{ i18n.priority_critical_hint || 'Must have' }}</option>
            </select>
          </div>
          
          <div class="roadmap-form-group">
            <label class="roadmap-form-label" :for="`${titleId}-external_link`">{{ i18n.external_link || 'External Link' }} ({{ i18n.optional || 'Optional' }})</label>
            <input :id="`${titleId}-external_link`"
              v-model="form.external_link"
              type="url"
              class="roadmap-form-control"
              :placeholder="i18n.link_details || 'Link to more details or examples'"
            >
          </div>
        </form>
      </div>
      
      <div class="roadmap-modal-footer">
        <button @click="$emit('close')" class="roadmap-btn roadmap-btn-secondary">
          {{ i18n.cancel || 'Cancel' }}
        </button>
        <button @click="handleSubmit" class="roadmap-btn roadmap-btn-primary">
          {{ i18n.submit_suggestion || 'Submit Suggestion' }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useDialog } from '../composables/useDialog'
import { reactive, inject, computed } from 'vue'

const props = defineProps({
  categories: Array
})

const emit = defineEmits(['submit', 'close'])
const { dialogRef, titleId } = useDialog(() => emit('close'))

const config = inject('$roadmapConfig')
const i18n = config?.i18n || {}

// Check if user is guest and if Pro features are enabled
const isGuest = computed(() => !config?.user || !config?.user?.ID)
const isPro = computed(() => config?.is_pro || false)
const guestSuggestionsEnabled = computed(() => config?.settings?.enable_guest_suggestions || false)

const form = reactive({
  title: '',
  description: '',
  category: '',
  priority: '',
  external_link: '',
  guest_name: '',
  guest_email: '',
  website: '' // honeypot: stays empty for real users; bots fill it
})

// No reset here: App closes (unmounts) the modal only when the server accepts
// the suggestion, so a failed submit keeps what the member typed and the next
// open starts empty.
const handleSubmit = () => {
  if (form.title && form.description) {
    emit('submit', { ...form })
  }
}
</script>