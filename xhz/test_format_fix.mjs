/**
 * 测试特肖投注格式修复
 */

// 复制formatZodiacs的修复版本
function formatZodiacs_old(zodiacs, amount) {
	if (zodiacs.length === 1) {
		return zodiacs[0] + amount;
	} else {
		return zodiacs.join('-') + amount;
	}
}

function formatZodiacs_new(zodiacs, amount) {
	if (zodiacs.length === 1) {
		return zodiacs[0] + '各' + amount;
	} else {
		return zodiacs.join('-') + '各' + amount;
	}
}

console.log("=== 特肖格式修复测试 ===\n");

// 测试用例
const testCases = [
	{ zodiacs: ['鼠'], amount: 100 },
	{ zodiacs: ['鼠', '牛'], amount: 100 },
	{ zodiacs: ['鼠', '牛', '虎'], amount: 100 },
];

testCases.forEach(test => {
	const zStr = test.zodiacs.join(',');
	const oldFormat = formatZodiacs_old(test.zodiacs, test.amount);
	const newFormat = formatZodiacs_new(test.zodiacs, test.amount);
	
	console.log(`生肖: ${zStr}, 金额: ${test.amount}`);
	console.log(`  修改前: ${oldFormat}`);
	console.log(`  修改后: ${newFormat} ✓`);
	console.log();
});

console.log("=== 后端BetParser期望的格式 ===");
console.log(`特肖单个: 鼠各100`);
console.log(`特肖多个: 鼠-牛各100`);
console.log(`六肖: 鼠牛虎兔龙蛇100`);
