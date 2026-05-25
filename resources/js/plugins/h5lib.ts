const lib: Record<string, {
  src: string
  dom: HTMLElement|null
  init: (first: boolean) => void;
}> = {
  // 阿里云验证码v2
  aliyun_captcha: {
    src: 'https://o.alicdn.com/captcha-frontend/aliyunCaptcha/AliyunCaptcha.js',
    dom: null,
    init: (first) => {
      if (first) {
        (globalThis as any).AliyunCaptchaConfig = {
          region: "cn",
          prefix: import.meta.env.VITE_ALIYUN_CAPTCHA_PREFIX,
        };
      }
    }
  },
};

function libLoad(name: string, callback: () => void) {
  if (Object.hasOwnProperty.call(lib, name)) {
    if (lib[name].dom === null) {
      const remote = document.createElement('script');
      remote.id = 'remote-lib-' + name;
      remote.type = 'text/javascript';
      remote.src = lib[name].src;
      remote.onload = () => {
        lib[name].init(true);
        callback();
      };
      lib[name].dom = remote;
      document.body.appendChild(remote);
    } else {
      lib[name].init(false);
      callback();
    }
  }
}

export {
  libLoad
}
