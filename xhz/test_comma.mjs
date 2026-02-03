import { validateBet } from './h5/utils/betValidator.js';

const tests = [
  '鼠,龙,猴/100',
  '鼠,龙,猴100',
  '鼠-龙-猴/100'
];

tests.forEach(test => {
  const result = validateBet(test);
  console.log('输入:', test);
  console.log('结果:', result.isValid ? '✓ ' + result.playType : '✗ ' + result.error);
  if (result.isValid) console.log('后端格式:', result.content);
  console.log();
});
