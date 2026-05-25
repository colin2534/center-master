import axios from 'axios';
import type { AxiosRequestConfig } from 'axios';
import { SHA256 } from 'crypto-js';
import dayjs from 'dayjs';
import dayjs_utc from 'dayjs/plugin/utc';
import type {App} from 'vue';

export type ApiResponse = {
  // 本次请求的状态
  status: 'fail' | 'success' | 'need_login' | 'Unauthorized access' | 'NOT_OPEN_ARCHIVE_SERVICE';
  // 状态消息
  message: string;
  // 后端响应数据
  data: any;
};

export type PaginatorQueryResponse_Meta_Pagination = {
  count: number, // 本页数量
  current_page: number, // 当前页码
  per_page: number, // 每页数量
  total: number, // 总计数量
  total_pages: number, // 总页数
}
export type PaginatorQueryResponse_Meta = {
  pagination: PaginatorQueryResponse_Meta_Pagination
}
/**
 * 分页查询后端数据结构
 */
export type PaginatorQueryResponse = {
  list: any[], // 查询结果数据列表
  meta: PaginatorQueryResponse_Meta,
  extends: Record<any, any> // 扩展数据，常用于返回type对应的名称、所有的状态列表等常数
};



const Api = {
  options: {
    // 后端要求登录时，跳转到这个地址
    loginPath: '/account/login',
  },
  dayjs,
  // axios的封装，后端接口请求函数
  Request(
    options: AxiosRequestConfig,
    success: (value: ApiResponse) => void,
    fail?: (value: Record<any, any>) => void,
    _finally?: () => void
  ) {
    axios(options)
      .then(result => {
        const d = result.data as ApiResponse;
        // 如果返回参数result.data.status=='need_login'，会自动跳转到Api.options.loginPath参数所设定的页面
        if (d?.status == 'need_login') {
          if (location.hash.indexOf(`#${this.options.loginPath}`) == -1) {
            location.href = `#${this.options.loginPath}?back=${encodeURIComponent(location.hash)}`;
          }
        } else if (d?.status == 'NOT_OPEN_ARCHIVE_SERVICE') {
          location.hash = '/archive/openService';
        } else {
          success(result.data);
        }
      })
      .catch(error => {
        if (fail) fail(error);
      })
      .finally(() => {
        if (_finally) _finally();
      });
  },
  // 对Request的封装，将本次请求post的Content-Type设置为application/json
  json(
    options: AxiosRequestConfig,
    success: (value: ApiResponse) => void,
    fail?: (value: Record<any, any>) => void,
    _finally?: () => void
  ) {
    options.method = 'post';
    if (!options.headers) options.headers = {};
    options.headers['Content-Type'] = 'application/json';

    this.Request(options, success, fail, _finally);
  },
  findVnode(object: any, targetName: string): any {
    if (object?.name == targetName) {
      return object;
    } else {
      return this.findVnode(object.$parent, targetName);
    }
  },
  stringToSHA256(text: string): string {
    return SHA256(text).toString();
  },
  // 每个一段时间请求一次后端，保持会话存活
  sessionKeepAlive: {
    path: '',
    timer: 0,
    start() {
      console.debug('sessionKeepAlive Start');
      // @ts-ignore
      this.timer = setInterval(() => {
        Api.Request({
          url: this.path,
          method: 'GET'
        }, result => {
          console.debug('sessionKeepAlive Success');
        });
      }, 1000 * 60 * 10);
    },
    stop() {
      clearTimeout(this.timer);
    }
  }
};

(() => {
  Api.dayjs.extend(dayjs_utc);
})();


export {
  Api
}

export default {
  install(app: App): void {
    app.config.globalProperties.$api = Api;
  }
};
