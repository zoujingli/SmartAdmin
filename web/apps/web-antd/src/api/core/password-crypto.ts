export interface PasswordCipherPayload {
  kid: string;
  nonce: string;
  ciphertext: string;
}

export type PasswordPurposeKey =
  | 'authChangeNew'
  | 'authChangeOld'
  | 'authLogin'
  | 'userCreate'
  | 'userReset'
  | 'userUpdate';

/**
 * 保留密码字段处理的统一入口。
 *
 * 密码通过 HTTPS 直接提交，服务端继续负责密码校验和哈希存储。参数保留是为了兼容
 * 已有调用方，旧版本提交的 RSA 加密对象仍可由后端读取。
 */
export async function encryptPasswordFields<T extends Record<string, any>>(
  data: T,
  purposes: Partial<Record<keyof T & string, string>>,
  _options: { parametersUrl: string },
): Promise<T> {
  void purposes;
  return data;
}
