/**
 * 将秒转换为文字
 * @param time
 */
export function timeToString(time: number) {
  let t = time;
  let s = '';
  if (t >= 86400) {
    s += Math.floor(t / 86400) + '天';
    t = t % 86400;
  }
  if (t >= 3600) {
    s += Math.floor(t / 3600) + '小时';
    t = t % 3600;
  }
  if (t > 60) {
    s += Math.floor(t / 60) + '分';
    t = t % 60;
  }
  if (t) s += t + '秒';
  return s;
}

export function arrayBufferToBase64(buffer: ArrayBuffer) {
  return window.btoa(String.fromCharCode(...new Uint8Array(buffer)));
}

export function uint8ArrayToBase64(buffer: Uint8Array) {
  return window.btoa(String.fromCharCode(...buffer));
}

/**
 * 生成aes key
 * @constructor
 */
export async function AESGenerateKey() {
  const key = window.crypto.getRandomValues(new Uint8Array(32));
  const cyptoKey = await crypto.subtle.importKey(
    'raw',
    key,
    {
      name: 'AES-CBC',
      length: 256,
    },
    true,
    ['encrypt', 'decrypt'],
  );
  return {
    cyptoKey,
    str: btoa(String.fromCharCode.apply(null, Array.from(key))),
  };
}

/**
 * aes 加密数据
 * @param key
 * @param data
 * @constructor
 */
export async function AESEncrypt(key: CryptoKey, data: string) {
  const iv = window.crypto.getRandomValues(new Uint8Array(16));
  const d = await crypto.subtle.encrypt(
    {
      name: 'AES-CBC',
      iv,
    },
    key,
    new TextEncoder().encode(data),
  );
  return {
    data: btoa(String.fromCharCode.apply(null, Array.from(new Uint8Array(d)))),
    iv: btoa(String.fromCharCode.apply(null, Array.from(iv))),
  };
}

export async function RSAImportKey(pem: string) {
  const base64decode = window.atob(pem);
  const buffer = new Uint8Array(base64decode.length);
  for (let i = 0; i < base64decode.length; i++) {
    buffer[i] = base64decode.charCodeAt(i);
  }

  return window.crypto.subtle.importKey(
    'spki',
    buffer,
    {
      name: 'RSA-OAEP',
      hash: {
        name: 'SHA-1',
      },
    },
    true,
    ['encrypt'],
  );
}

/**
 * rsa 加密
 * @param key
 * @param data
 * @constructor
 */
export async function RSAEncrypt(key: CryptoKey, data: string) {
  const d = await window.crypto.subtle.encrypt(
    {
      name: 'RSA-OAEP',
    },
    key,
    new TextEncoder().encode(data),
  );
  return window.btoa(String.fromCharCode.apply(null, Array.from(new Uint8Array(d))));
}

/**
 * 时间格式化，将秒转换为00:00:00格式
 * @param seconds
 */
export function timeFormat(seconds: number) {
  let h = 0;
  let m = 0;
  let s = 0;
  if (seconds > 3600) {
    h = Math.trunc(seconds / 3600);
  }
  if (seconds > 60) {
    m = Math.trunc((seconds - h * 3600) / 60);
  }
  s = Math.trunc(seconds - h * 3600 - m * 60);
  return (
    (h > 0 ? h.toString().padStart(2, '0') + ':' : '') +
    (m > 0 ? m.toString().padStart(2, '0') + ':' : '00:') +
    s.toString().padStart(2, '0')
  );
}
