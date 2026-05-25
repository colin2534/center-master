<script>
export default {
  name: 'Paginator',
  props: {
    count: {
      type: Number,
      default: 0,
    },
    current_page: {
      type: Number,
      required: true,
    },
    per_page: {
      type: Number,
      default: 15,
    },
    total: {
      type: Number,
      default: 0,
    },
    total_pages: {
      type: Number,
      required: true,
    },
  },
  emits: [
    'pageChange'
  ],
  computed: {
    pages() {
      const result = []
      const { current_page, total_pages } = this

      if (total_pages <= 1) return result

      const leftBound = Math.max(2, current_page - 4)
      const rightBound = Math.min(total_pages - 1, current_page + 4)

      // 第一页
      result.push(1)

      // 左侧省略号
      if (leftBound > 2) {
        result.push('ellipsis')
      }

      // 中间页码
      for (let i = leftBound; i <= rightBound; i++) {
        result.push(i)
      }

      // 右侧省略号
      if (rightBound < total_pages - 1) {
        result.push('ellipsis')
      }

      // 最后一页
      if (total_pages > 1) {
        result.push(total_pages)
      }

      return result
    },
  },
  methods: {
    handlePageChange(page) {
      if (page !== this.current_page && page >= 1 && page <= this.total_pages) {
        this.$emit('pageChange', page)
      }
    },
    goToPrev() {
      if (this.current_page > 1) {
        this.$emit('pageChange', this.current_page - 1)
      }
    },
    goToNext() {
      if (this.current_page < this.total_pages) {
        this.$emit('pageChange', this.current_page + 1)
      }
    },
    goToFirst() {
      if (this.current_page !== 1) {
        this.$emit('pageChange', 1)
      }
    },
    goToLast() {
      if (this.current_page !== this.total_pages) {
        this.$emit('pageChange', this.total_pages)
      }
    },
  },
}
</script>

<template>
  <nav
    v-if="total_pages > 1"
    class="flex items-center justify-center gap-1 mt-5"
    aria-label="分页导航"
  >
    <!-- 首页 -->
    <button
      type="button"
      class="flex h-10 w-10 items-center justify-center rounded-md border border-neutral-200 bg-white text-neutral-600 transition-colors hover:bg-neutral-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-800 dark:bg-neutral-950 dark:text-neutral-400 dark:hover:bg-neutral-900"
      :disabled="current_page === 1"
      @click="goToFirst"
      aria-label="首页"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="20"
        height="20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M11 17l-5-5 5-5" />
        <path d="M18 17l-5-5 5-5" />
      </svg>
    </button>

    <!-- 上一页 -->
    <button
      type="button"
      class="flex h-10 w-10 items-center justify-center rounded-md border border-neutral-200 bg-white text-neutral-600 transition-colors hover:bg-neutral-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-800 dark:bg-neutral-950 dark:text-neutral-400 dark:hover:bg-neutral-900"
      :disabled="current_page === 1"
      @click="goToPrev"
      aria-label="上一页"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="20"
        height="20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="m15 18-6-6 6-6" />
      </svg>
    </button>

    <!-- 页码列表 -->
    <template v-for="(page, index) in pages" :key="index">
      <button
        v-if="typeof page === 'number'"
        type="button"
        class="flex h-10 min-w-10 items-center justify-center rounded-md border border-neutral-200 bg-white px-3 text-sm font-medium text-neutral-600 transition-colors hover:bg-neutral-50 hover:text-neutral-900 dark:border-neutral-800 dark:bg-neutral-950 dark:text-neutral-400 dark:hover:bg-neutral-900 dark:hover:text-neutral-100"
        :class="{
          '!bg-neutral-900 !text-white hover:!bg-neutral-900 hover:!text-white dark:!bg-neutral-100 dark:!text-neutral-900 dark:hover:!bg-neutral-100 dark:hover:!text-neutral-900':
            page === current_page,
        }"
        @click="handlePageChange(page)"
        :aria-current="page === current_page ? 'page' : undefined"
      >
        {{ page }}
      </button>
      <span
        v-else
        class="flex h-10 w-10 items-center justify-center text-neutral-400 dark:text-neutral-600"
      >
        ...
      </span>
    </template>

    <!-- 下一页 -->
    <button
      type="button"
      class="flex h-10 w-10 items-center justify-center rounded-md border border-neutral-200 bg-white text-neutral-600 transition-colors hover:bg-neutral-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-800 dark:bg-neutral-950 dark:text-neutral-400 dark:hover:bg-neutral-900"
      :disabled="current_page === total_pages"
      @click="goToNext"
      aria-label="下一页"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="20"
        height="20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="m9 18 6-6-6-6" />
      </svg>
    </button>

    <!-- 末页 -->
    <button
      type="button"
      class="flex h-10 w-10 items-center justify-center rounded-md border border-neutral-200 bg-white text-neutral-600 transition-colors hover:bg-neutral-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-800 dark:bg-neutral-950 dark:text-neutral-400 dark:hover:bg-neutral-900"
      :disabled="current_page === total_pages"
      @click="goToLast"
      aria-label="末页"
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="20"
        height="20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M13 17l5-5-5-5" />
        <path d="M6 17l5-5-5-5" />
      </svg>
    </button>
  </nav>
</template>
