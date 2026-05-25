import type { App } from "vue";

// 后端 a 接口 url 定义合集
export const ApiPath = {
  userCenter: {
    index: {
      index: 'user/index',
    },
    account: {
      login: '/user/login',
      getCode: '/user/getCode',
      info: '/user/info',
      logout: '/user/logout',
    },
    address: {
      list: '/user/address/list',
      detail: '/user/address/:id',
      save: '/user/address',
      action: '/user/address/:id/action',
    },
    shop: {
      packageList: '/user/shop/package/list',
      packageDetail: '/user/shop/package/:id',
      packageBuy: '/user/shop/package/:id/buy',
      orders: '/user/shop/orders',
      orderDetail: '/user/shop/order/:id',
    },
    order: {
      list: '/user/order/list',
      detail: '/user/order/:id',
    },
    testcard: {
      setting: {
        get: '/user/testcard/setting',
        uploadLogo: '/user/testcard/setting/logo',
        deleteLogo: '/user/testcard/setting/logo/delete',
        saveInfoForm: '/user/testcard/setting/info_form',
      },
      query: '/user/testcard/query',
      queryDetail: '/user/testcard/query/:id',
      queryUpdateNote: '/user/testcard/query/:id/note',
      queryResetPassword: '/user/testcard/query/:id/resetPassword',
      queryToggleViewReport: '/user/testcard/query/:id/toggleViewReport',
      queryGetReportUrl: '/user/testcard/query/:id/getReportUrl',
      queryAddToGroup: '/user/testcard/query/addToGroup',
      group: '/user/testcard/group',
      groupUpdateNote: '/user/testcard/group/:id/note',
      groupDelete: '/user/testcard/group/:id',
    },
    workflow_v2: {
      create: '/user/workflow_v2/create',
      detail: '/user/workflow_v2/detail',
    },
    archive: {
      // 档案管理
      list: '/user/archive/list',
      create: '/user/archive',
      detail: '/user/archive/:id',
      update: '/user/archive/:id',
      delete: '/user/archive/:id',
      startAnalyze: '/user/archive/:id/start-analyze',
      analyzes: '/user/archive/:id/analyzes',
      // 档案资料 - 更新为实际路由
      dataList: '/user/archive/data/list/:id',
      dataDetail: '/user/archive/data/:id',
      createData: '/user/archive/:id/data',
      updateData: '/user/archive/data/:id',
      deleteData: '/user/archive/data/:id',
      // 咨询记录 - 更新为实际路由
      analyzeList: '/user/archive/analyze/list/:id',
      analyzeDetail: '/user/archive/analyze/:id',
      completeAnalyze: '/user/archive/analyze/:id/complete',
      generateSolutions: '/user/archive/analyze/:id/generate-solutions',
      solutionsStatus: '/user/archive/analyze/:id/solutions-status',
      // AI对话
      messageDetail: '/user/archive/message/:id',
      createMessage: '/user/archive/message/create',
      message: '/user/archive/message/:id',
      sendMessage: '/user/archive/message/:id/send',
      messageStatus: '/user/archive/message/:id/status',
      startNewMessage: '/user/archive/:id/message/start-new',
      messageRetry: '/user/archive/message/:id/retry',
      messageRoles: '/user/archive/message/roles',
      // 导入
      import: {
        anps: '/user/archive/import/anps/:id', // 青少年学能
        ascp: '/user/archive/import/ascp/:id', // 高中生涯
      },
    },
  },
  admin: {
    login: '/admin/login',
    info: '/api/admin/info',
    logout: '/api/admin/logout',
  },
  order: {
    pay: '/order/pay',
    pay_check: '/order/pay_check',
  },
  testcard: {
    login: '/testcard/login',
    logout: '/testcard/logout',
    index: '/testcard/index',
    start: '/testcard/index/start',
    report: '/testcard/index/report',
  },
};
export default {
  install(app: App): void {
    app.config.globalProperties.$path = ApiPath;
  }
}
