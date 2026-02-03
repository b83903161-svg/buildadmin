import { validateBet } from './h5/utils/betValidator.js';

// 重新定义validator以添加日志
const zodiacMap = {
	'鼠': 1, '牛': 2, '虎': 3, '兔': 4, '龙': 5, '蛇': 6,
	'马': 7, '羊': 8, '猴': 9, '鸡': 10, '狗': 11, '猪': 12,
};

const zodiacsCharClass = Object.keys(zodiacMap).join('');
console.log('Character class:', zodiacsCharClass);
console.log('Character class length:', zodiacsCharClass.length);

const tests = [
	'鼠,龙,猴/100',
	'鼠-龙-猴/100',
	'鼠龙猴/100'
];

tests.forEach(test => {
	console.log('\n测试:', test);
	
	// 测试有"/"的正则
	const regex1 = new RegExp(`^([${zodiacsCharClass}]+(?:[-,，][${zodiacsCharClass}]+)*)\/(\d+)$`);
	const match1 = test.match(regex1);
	console.log('有/的正则:', regex1.source);
	console.log('有/的匹配:', match1 ? 'YES' : 'NO');
	
	// 测试没有"/"的正则
	const regex2 = new RegExp(`^([${zodiacsCharClass}]+(?:[-,，][${zodiacsCharClass}]+)*)(\d+)$`);
	const match2 = test.match(regex2);
	console.log('没/的正则:', regex2.source);
	console.log('没/的匹配:', match2 ? 'YES' : 'NO');
	
	// 使用原始validator
	const result = validateBet(test);
	console.log('validateBet结果:', result.isValid ? '✓' : '✗', result.isValid ? result.playType : result.error);
});
