<template>
  <div class="roadmap-board">
    <div class="roadmap-board-columns" tabindex="0" role="region" :aria-label="i18n.board_label || 'Roadmap board'">
      <div 
        v-for="status in statuses"
        :key="status.id"
        class="roadmap-board-column"
      >
        <div class="roadmap-board-header">
          <h3>{{ status.name }}</h3>
          <span class="roadmap-board-count">{{ getItemsByStatus(status.slug).length }}</span>
        </div>
        
        <div 
          class="roadmap-board-items"
          :data-status="status.slug"
          @drop="handleDrop($event, status.slug)"
          @dragover.prevent
          @dragenter.prevent
        >
          <RoadmapItem
            v-for="item in getItemsByStatus(status.slug)"
            :key="item.id"
            :item="item"
            :mode="mode"
            :can-edit="canEdit"
            :draggable="mode === 'manage' && proFeatures?.dragdrop_enabled"
            @update="$emit('update-item', item.id, $event)"
            @delete="$emit('delete-item', item.id)"
            @vote="$emit('vote', item.id, $event)"
            @comment="$emit('comment', item)"
            @dragstart="handleDragStart($event, item)"
            @click="$emit('item-click', item)"
            @edit="$emit('edit-item', item)"
          />
          
          <div 
            v-if="getItemsByStatus(status.slug).length === 0"
            class="roadmap-board-empty"
          >
            <p class="roadmap-board-empty-text">{{ i18n.no_items_in || 'No items in' }} {{ status.name.toLowerCase() }}</p>
            <p class="roadmap-board-empty-hint">
              <template v-if="mode === 'manage' && canEdit">
                {{ i18n.drag_items_hint || 'Drag items here or create new ones' }}
              </template>
              <template v-else>
                {{ i18n.items_appear_hint || 'Items will appear here when added' }}
              </template>
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, inject } from 'vue'
import RoadmapItem from './RoadmapItem.vue'

const config = inject('$roadmapConfig', {})
const i18n = config?.i18n || {}

const props = defineProps({
  items: {
    type: Array,
    required: true
  },
  statuses: {
    type: Array,
    required: true
  },
  mode: {
    type: String,
    default: 'view'
  },
  canEdit: {
    type: Boolean,
    default: false
  },
  proFeatures: {
    type: Object,
    default: () => ({})
  }
})

const emit = defineEmits(['update-item', 'delete-item', 'vote', 'comment', 'item-click', 'edit-item'])

// Methods
const getItemsByStatus = (statusSlug) => {
  const filtered = props.items.filter(item => 
    item.status && Array.isArray(item.status) && item.status.some(s => s.slug === statusSlug)
  )
  
  // Debug logging
  if (statusSlug === 'planned' && props.items.length > 0) {
    // Filtering items by status
  }
  
  return filtered
}

// Drag and Drop handlers
let draggedItem = null

const handleDragStart = (event, item) => {
  draggedItem = item
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/html', event.target.innerHTML)
}

const handleDrop = (event, newStatus) => {
  event.preventDefault()
  
  if (!draggedItem || !props.proFeatures?.dragdrop_enabled) {
    return
  }
  
  // Emit update event to change item status
  emit('update-item', draggedItem.id, { status: newStatus })
  
  draggedItem = null
}
</script>

<style lang="scss" scoped>
@keyframes roadmap-board-more {
  0%, 90% { mask-image: linear-gradient(to right, black calc(100% - 56px), transparent); }
  100% { mask-image: linear-gradient(to right, black 100%, transparent); }
}
@keyframes roadmap-board-more-rtl {
  0%, 90% { mask-image: linear-gradient(to left, black calc(100% - 56px), transparent); }
  100% { mask-image: linear-gradient(to left, black 100%, transparent); }
}

.roadmap-board {
  &-columns {
    // A kanban needs one column per status side by side. auto-fit + 1fr wrapped
    // them into rows as soon as the container was narrower than
    // columns x 300px, which on a typical sidebar theme (~800px) turned five
    // statuses into a three-row grid that no longer reads as a board.
    // Scroll horizontally instead of wrapping. At 200px the five
    // default statuses fit the 1100px a 1140px theme page leaves; wider pages share the rest.
    display: grid;
    grid-auto-flow: column;
    grid-auto-columns: minmax(200px, 1fr);
    gap: 20px;
    margin-top: 30px;
    overflow-x: auto;
    overscroll-behavior-x: contain;
    padding-bottom: 8px;
    scrollbar-width: thin;

    // Fade the right edge while more columns wait there. The scroll timeline is
    // inactive when nothing overflows, so a board that fits gets no fade.
    @supports (animation-timeline: scroll()) {
      animation: roadmap-board-more linear both;
      animation-timeline: scroll(self inline);

      [dir="rtl"] & {
        animation-name: roadmap-board-more-rtl;
      }
    }
  }

  @media (max-width: 640px) {
    &-columns {
      // On a phone a horizontal board is unusable, so stack instead. Each
      // column gets full width and the list scrolls vertically as normal.
      grid-auto-flow: row;
      grid-auto-columns: auto;
      overflow-x: visible;
      animation: none;
    }
  }
  
  &-column {
    background: var(--rm-surface-alt);
    border-radius: var(--rm-radius);
    padding: 15px;
    min-height: 400px;
  }
  
  &-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 15px;
    
    h3 {
      margin: 0;
      font-size: 16px;
      font-weight: 600;
    }
  }
  
  &-count {
    background: var(--rm-border);
    // Muted text on the border-grey pill is under 4.5:1 in both modes.
    color: var(--rm-text);
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
  }
  
  &-items {
    display: flex;
    flex-direction: column;
    gap: 12px;
    min-height: 300px;
    
    &.drag-over {
      background: var(--roadmap-accent-tint);
      border: 2px dashed var(--roadmap-accent);
      border-radius: 4px;
    }
  }
  
  &-empty {
    text-align: center;
    padding: 60px 20px;
    
    &-text {
      margin: 0 0 8px 0;
      font-size: 16px;
      color: var(--rm-muted);
      font-weight: 500;
    }

    &-hint {
      margin: 0;
      font-size: 14px;
      color: var(--rm-muted);
    }
  }
}
</style>