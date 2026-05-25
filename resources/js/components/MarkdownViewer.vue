<script lang="ts">
import MarkdownIt from 'markdown-it';
import { defineComponent } from 'vue';

export default defineComponent({
  name: 'MarkdownViewer',
  props: {
    content: {
      type: String,
      required: true,
      default: '',
    },
  },
  data() {
    return {
      md: new MarkdownIt({
        html: true,
        linkify: true,
        typographer: true,
      }),
    };
  },
  computed: {
    renderedContent(): string {
      if (!this.content) return '';
      return this.md.render(this.content);
    },
  },
});
</script>

<template>
  <div class="markdown-viewer" v-html="renderedContent" />
</template>

<style scoped>
/* GitHub Markdown Light 样式 - 私有化 */
.markdown-viewer {
  /* 基础样式 */
  -ms-text-size-adjust: 100%;
  -webkit-text-size-adjust: 100%;
  margin: 0;
  color: #1f2328;
  background-color: #ffffff;
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Noto Sans',
    Helvetica, Arial, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji';
  font-size: 14px;
  line-height: 1.6;
  word-wrap: break-word;
}

/* 标题样式 */
.markdown-viewer :deep(h1),
.markdown-viewer :deep(h2),
.markdown-viewer :deep(h3),
.markdown-viewer :deep(h4),
.markdown-viewer :deep(h5),
.markdown-viewer :deep(h6) {
  margin-top: 24px;
  margin-bottom: 16px;
  font-weight: 600;
  line-height: 1.25;
  color: #1f2328;
}

.markdown-viewer :deep(h1) {
  font-size: 2em;
  border-bottom: 1px solid #d0d7de;
  padding-bottom: 0.3em;
}

.markdown-viewer :deep(h2) {
  font-size: 1.5em;
  border-bottom: 1px solid #d0d7de;
  padding-bottom: 0.3em;
}

.markdown-viewer :deep(h3) {
  font-size: 1.25em;
}

.markdown-viewer :deep(h4) {
  font-size: 1em;
}

.markdown-viewer :deep(h5) {
  font-size: 0.875em;
}

.markdown-viewer :deep(h6) {
  font-size: 0.85em;
  color: #656d76;
}

/* 段落和文本 */
.markdown-viewer :deep(p) {
  margin-top: 0;
  margin-bottom: 16px;
}

.markdown-viewer :deep(a) {
  color: #0969da;
  text-decoration: none;
}

.markdown-viewer :deep(a:hover) {
  text-decoration: underline;
}

/* 列表 */
.markdown-viewer :deep(ul),
.markdown-viewer :deep(ol) {
  margin-top: 0;
  margin-bottom: 16px;
  padding-left: 2em;
}

.markdown-viewer :deep(ul) {
  list-style-type: disc;
}

.markdown-viewer :deep(ol) {
  list-style-type: decimal;
}

.markdown-viewer :deep(li) {
  margin-bottom: 0.25em;
}

.markdown-viewer :deep(li + li) {
  margin-top: 0.25em;
}

/* 代码 */
.markdown-viewer :deep(code) {
  padding: 0.2em 0.4em;
  margin: 0;
  font-size: 85%;
  white-space: break-spaces;
  background-color: rgba(175, 184, 193, 0.2);
  border-radius: 6px;
  font-family: ui-monospace, SFMono-Regular, 'SF Mono', Menlo, Consolas,
    'Liberation Mono', monospace;
}

.markdown-viewer :deep(pre) {
  padding: 16px;
  overflow: auto;
  font-size: 85%;
  line-height: 1.45;
  background-color: #f6f8fa;
  border-radius: 6px;
  margin-bottom: 16px;
  word-wrap: normal;
}

.markdown-viewer :deep(pre code) {
  display: inline;
  padding: 0;
  margin: 0;
  overflow: visible;
  line-height: inherit;
  word-wrap: normal;
  background-color: transparent;
  border: 0;
}

/* 引用块 */
.markdown-viewer :deep(blockquote) {
  margin: 0;
  padding: 0 1em;
  color: #656d76;
  border-left: 0.25em solid #d0d7de;
  margin-bottom: 16px;
}

.markdown-viewer :deep(blockquote > :first-child) {
  margin-top: 0;
}

.markdown-viewer :deep(blockquote > :last-child) {
  margin-bottom: 0;
}

/* 表格 */
.markdown-viewer :deep(table) {
  border-spacing: 0;
  border-collapse: collapse;
  margin-bottom: 16px;
  width: 100%;
  overflow: auto;
  display: block;
}

.markdown-viewer :deep(table th) {
  font-weight: 600;
  padding: 6px 13px;
  border: 1px solid #d0d7de;
  background-color: #f6f8fa;
}

.markdown-viewer :deep(table td) {
  padding: 6px 13px;
  border: 1px solid #d0d7de;
}

.markdown-viewer :deep(table tr) {
  background-color: #ffffff;
  border-top: 1px solid #d0d7de;
}

.markdown-viewer :deep(table tr:nth-child(2n)) {
  background-color: #f6f8fa;
}

/* 水平线 */
.markdown-viewer :deep(hr) {
  height: 0.25em;
  padding: 0;
  margin: 24px 0;
  background-color: #d0d7de;
  border: 0;
}

/* 图片 */
.markdown-viewer :deep(img) {
  max-width: 100%;
  box-sizing: content-box;
  background-color: #ffffff;
}

/* 强调 */
.markdown-viewer :deep(strong) {
  font-weight: 600;
}

.markdown-viewer :deep(em) {
  font-style: italic;
}

/* 删除线 */
.markdown-viewer :deep(del) {
  text-decoration: line-through;
}

/* 任务列表 */
.markdown-viewer :deep(input[type='checkbox']) {
  margin-right: 0.5em;
}

/* 嵌套列表 */
.markdown-viewer :deep(ul ul),
.markdown-viewer :deep(ul ol),
.markdown-viewer :deep(ol ol),
.markdown-viewer :deep(ol ul) {
  margin-top: 0;
  margin-bottom: 0;
}

/* 定义列表 */
.markdown-viewer :deep(dl) {
  padding: 0;
  margin-bottom: 16px;
}

.markdown-viewer :deep(dl dt) {
  padding: 0;
  margin-top: 16px;
  font-size: 1em;
  font-style: italic;
  font-weight: 600;
}

.markdown-viewer :deep(dl dd) {
  padding: 0 16px;
  margin-bottom: 16px;
}

/* 脚注 */
.markdown-viewer :deep(sup) {
  font-size: smaller;
  vertical-align: super;
}

/* 高亮 */
.markdown-viewer :deep(mark) {
  background-color: #fff8c5;
  color: #1f2328;
  padding: 0.2em 0.4em;
  border-radius: 3px;
}

/* 下标和上标 */
.markdown-viewer :deep(sub),
.markdown-viewer :deep(sup) {
  font-size: 75%;
  line-height: 0;
  position: relative;
  vertical-align: baseline;
}

.markdown-viewer :deep(sub) {
  bottom: -0.25em;
}

.markdown-viewer :deep(sup) {
  top: -0.5em;
}
</style>
