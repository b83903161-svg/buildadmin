// 这个脚本在浏览器控制台执行，用来调试投注问题

console.log('=== 投注调试工具 ===\n');

// 1. 检查validateBet函数
console.log('【步骤1】检查validateBet函数是否存在...');
import { validateBet } from '@/utils/betValidator.js'
  .then(() => {
    console.log('✓ validateBet已成功导入');
    
    // 2. 测试validateBet
    console.log('\n【步骤2】测试validateBet函数...');
    const tests = ['鼠100', '鼠/100'];
    tests.forEach(test => {
      const result = validateBet(test);
      console.log(`\n输入: "${test}"`);
      if (result.isValid) {
        console.log(`✓ 验证通过`);
        console.log(`  playType: ${result.playType}`);
        console.log(`  content: ${result.content}`);
        console.log(`  totalAmount: ${result.totalAmount}元`);
      } else {
        console.log(`✗ 验证失败: ${result.error}`);
      }
    });
  })
  .catch(e => {
    console.error('✗ 导入validateBet失败:', e);
  });

// 3. 检查WebSocket连接
console.log('\n【步骤3】检查WebSocket连接...');
import('@/api/index.js')
  .then(module => {
    const { wsManager } = module;
    const state = wsManager.getState();
    console.log(`WebSocket连接状态: ${state.isConnected ? '已连接' : '未连接'}`);
    console.log('状态对象:', state);
  })
  .catch(e => {
    console.error('✗ 获取wsManager失败:', e);
  });

// 4. 检查本地存储
console.log('\n【步骤4】检查本地存储...');
const userInfo = uni.getStorageSync('userInfo');
const token = uni.getStorageSync('token');
const userId = uni.getStorageSync('userId');

console.log('userInfo:', userInfo);
console.log('token:', token);
console.log('userId:', userId);

if (userInfo && userInfo.money !== undefined) {
  const balance = userInfo.money;
  console.log(`当前余额: ${balance}元`);
}

console.log('\n=== 调试完毕 ===');
