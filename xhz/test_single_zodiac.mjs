import { validateBet } from './h5/utils/betValidator.js';

const tests = [
  '鼠100',
  '鼠/100',
  '牛100',
  '牛/100',
  '虎100',
  '虎/100',
];

console.log('单个生肖投注测试：\n');

tests.forEach(test => {
  const result = validateBet(test);
  console.log(`输入: "${test}"`);
  if (result.isValid) {
    console.log(`✓ 验证通过 - ${result.playType}`);
    console.log(`  后端格式: ${result.content}`);
    console.log(`  总金额: ${result.totalAmount}元`);
  } else {
    console.log(`✗ 验证失败 - ${result.error}`);
  }
  console.log();
});
