// 这是一个前端测试脚本
// 复制生肖映射和validateTexiao函数到浏览器控制台测试

const zodiacMap = {
	'鼠': 1, '牛': 2, '虎': 3, '兔': 4, '龙': 5, '蛇': 6,
	'马': 7, '羊': 8, '猴': 9, '鸡': 10, '狗': 11, '猪': 12,
};

function extractZodiacs(str) {
	const zodiacs = [];
	for (let i = 0; i < str.length; i++) {
		const char = str[i];
		if (zodiacMap[char]) {
			zodiacs.push(char);
		}
	}
	return zodiacs;
}

function formatZodiacs(zodiacs, amount) {
	// 根据生肖个数决定格式
	if (zodiacs.length === 1) {
		return zodiacs[0] + '各' + amount;
	} else {
		return zodiacs.join('-') + '各' + amount;
	}
}

function validateTexiao(input) {
	console.log('=== validateTexiao 调试 ===');
	console.log('输入:', input);
	
	const zodiacsCharClass = Object.keys(zodiacMap).join('');
	console.log('生肖字符类:', zodiacsCharClass);
	
	// 尝试有"/"的格式
	let match = input.match(new RegExp(`^([${zodiacsCharClass}]+(?:[-,，][${zodiacsCharClass}]+)*)\/(\\d+)$`));
	console.log('有斜杠的正则结果:', match);
	
	if (match) {
		const zodiacsStr = match[1];
		const amount = parseInt(match[2], 10);
		console.log('提取的生肖字符串:', zodiacsStr, '金额:', amount);
		
		if (isNaN(amount) || amount <= 0) {
			return { isValid: false, error: '投注金额必须大于0' };
		}
		
		const zodiacs = extractZodiacs(zodiacsStr);
		console.log('解析得到的生肖:', zodiacs);
		
		if (zodiacs.length === 0) {
			return { isValid: false, error: '生肖格式不正确' };
		}
		
		const uniqueZodiacs = [...new Set(zodiacs)];
		const backendFormat = formatZodiacs(uniqueZodiacs, amount);
		
		return {
			isValid: true,
			playType: 'six_texiao',
			playName: '特肖',
			content: backendFormat,
			zodiacs: uniqueZodiacs,
			amount: amount,
		};
	}
	
	// 尝试没有"/"的格式
	match = input.match(new RegExp(`^([${zodiacsCharClass}]+(?:[-,，][${zodiacsCharClass}]+)*)(\\d+)$`));
	console.log('无斜杠的正则结果:', match);
	
	if (match) {
		const zodiacsStr = match[1];
		const amountStr = match[2];
		console.log('提取的生肖字符串:', zodiacsStr, '金额字符串:', amountStr);
		
		const tempZodiacs = extractZodiacs(zodiacsStr);
		console.log('临时解析得到的生肖:', tempZodiacs);
		
		if (tempZodiacs.length === 6 && amountStr.length >= 2) {
			console.log('可能是六肖，返回null');
			return null;
		}
		
		const amount = parseInt(amountStr, 10);
		if (isNaN(amount) || amount <= 0) {
			return { isValid: false, error: '投注金额必须大于0' };
		}
		
		const zodiacs = extractZodiacs(zodiacsStr);
		console.log('最终解析得到的生肖:', zodiacs);
		
		if (zodiacs.length === 0) {
			return { isValid: false, error: '生肖格式不正确' };
		}
		
		const uniqueZodiacs = [...new Set(zodiacs)];
		const backendFormat = formatZodiacs(uniqueZodiacs, amount);
		
		return {
			isValid: true,
			playType: 'six_texiao',
			playName: '特肖',
			content: backendFormat,
			zodiacs: uniqueZodiacs,
			amount: amount,
		};
	}
	
	console.log('两个正则都不匹配，返回null');
	return null;
}

// 测试用例
const testCases = ['鼠100', '鼠各100', '兔羊各100', '兔-羊100', '兔羊100'];

console.log('\n========== 特肖验证测试 ==========\n');
testCases.forEach(test => {
	console.log('\n--- 测试:', test, '---');
	const result = validateTexiao(test);
	console.log('结果:', result);
});
