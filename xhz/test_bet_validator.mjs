import { validateBet } from './h5/utils/betValidator.js';

// 测试用例
const testCases = [
	// 特码
	{ input: '1-2-3100', expected: 'six_tm', desc: '特码 - 没有/' },
	{ input: '1-2-3/100', expected: 'six_tm', desc: '特码 - 有/' },
	{ input: '1,12,13100', expected: 'six_tm', desc: '特码逗号 - 没有/' },
	{ input: '1,12,13/100', expected: 'six_tm', desc: '特码逗号 - 有/' },
	
	// 两面
	{ input: '大-双100', expected: 'six_liangmian', desc: '两面 - 没有/' },
	{ input: '大-双/100', expected: 'six_liangmian', desc: '两面 - 有/' },
	{ input: '大,双100', expected: 'six_liangmian', desc: '两面逗号 - 没有/' },
	{ input: '大,双/100', expected: 'six_liangmian', desc: '两面逗号 - 有/' },
	
	// 特肖
	{ input: '鸡100', expected: 'six_texiao', desc: '特肖单个 - 没有/' },
	{ input: '鸡/100', expected: 'six_texiao', desc: '特肖单个 - 有/' },
	{ input: '鸡龙100', expected: 'six_texiao', desc: '特肖多个 - 没有/' },
	{ input: '鸡龙/100', expected: 'six_texiao', desc: '特肖多个 - 有/' },
	{ input: '鸡-龙100', expected: 'six_texiao', desc: '特肖多个带分隔 - 没有/' },
	{ input: '鸡-龙/100', expected: 'six_texiao', desc: '特肖多个带分隔 - 有/' },
	{ input: '鼠,龙,猴100', expected: 'six_texiao', desc: '特肖多个逗号 - 没有/' },
	{ input: '鼠,龙,猴/100', expected: 'six_texiao', desc: '特肖多个逗号 - 有/' },
	
	// 六肖
	{ input: '鼠牛虎兔龙蛇100', expected: 'six_liuxiao', desc: '六肖 - 没有/' },
	{ input: '鼠牛虎兔龙蛇/100', expected: 'six_liuxiao', desc: '六肖 - 有/' },
	
	// 波色
	{ input: '红100', expected: 'six_bose', desc: '波色单个 - 没有/' },
	{ input: '红/100', expected: 'six_bose', desc: '波色单个 - 有/' },
	{ input: '蓝-红100', expected: 'six_bose', desc: '波色多个 - 没有/' },
	{ input: '蓝-红/100', expected: 'six_bose', desc: '波色多个 - 有/' },
];

console.log('投注验证测试结果：\n');
let passCount = 0;
let failCount = 0;

testCases.forEach(tc => {
	const result = validateBet(tc.input);
	const passed = result.isValid && result.playType === tc.expected;
	const status = passed ? '✓' : '✗';
	
	if (passed) {
		passCount++;
	} else {
		failCount++;
	}
	
	console.log(`${status} ${tc.desc}`);
	console.log(`  输入: ${tc.input}`);
	console.log(`  结果: ${result.isValid ? `成功 - ${result.playType}` : `失败 - ${result.error}`}`);
	if (result.isValid) {
		console.log(`  后端格式: ${result.content}`);
	}
	console.log();
});

console.log(`\n总结：${passCount} 通过，${failCount} 失败`);
