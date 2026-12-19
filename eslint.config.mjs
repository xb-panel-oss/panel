// 前端主题手写脚本的静态检查（CI「前端 JS 检查」会跑 npm run lint:theme）。
// 目前只开 no-undef：调用了未定义的函数/变量直接报错。
// 2026-12-10 PR #15 误删 isMobileLike() 导致所有跳转支付失败，就是这类错误。
import globals from "globals";

export default [
  {
    files: ["theme/*/assets/**/*.js", "theme/*/env*.js"],
    ignores: ["**/umi.js"], // 旧的编译产物，不检查
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: "script",
      globals: { ...globals.browser },
    },
    rules: {
      "no-undef": "error",
    },
  },
];
