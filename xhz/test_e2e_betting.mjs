#!/usr/bin/env node

/**
 * 端到端测试：模拟用户输入投注消息的完整流程
 */

import { validateBet } from './h5/utils/betValidator.js';

// 模拟PHP的BetParser
const zodiacMap = {
	'鼠': 1, '牛': 2, '虎': 3, '兔': 4, '龙': 5, '蛇': 6,
	'马': 7, '羊': 8, '猴': 9, '鸡': 10, '狗': 11, '猪': 12,
};

function parseTexiao(message) {
	if (!message.match(/^(.+?)(?:各)?(\d+)$/u)) {
		return false;
	}
	
	const match = message.match(/^(.+?)(?:各)?(\d+)$/u);
	const zodiacsStr = match[1].trim();
	const amount = parseInt(match[2], 10);
	
	// 检查是否包含分隔符
	if (!/[-,，]/.test(zodiacsStr)) {
		// 不包含分隔符，检查是否是单个生肖
		if (zodiacMap[zodiacsStr] && zodiacsStr.length === 1) {
			return {
				play_key: 'six_texiao',
				play_name: '特肖',
				content: zodiacsStr + '各' + amount,
			};
		} else {
			return false;
		}
	}
	
	// 包含分隔符，分割
	const zodiacs = message.split(/[-,，]+/).filter(z => {
		z = z.trim();
		return z && zodiacMap[z];
	});
	
	if (zodiacs.length < 1) {
		return false;
	}
	
	return {
		play_key: 'six_texiao',
		play_name: '特肖',
		content: zodiacs.join('-') + '各' + amount,
	};
}

// 测试用例
const testCases = [
	{
		name: '测试1: 鼠,龙,猴100（不带"/"）',
		userInput: '鼠,龙,猴100',
		description: '用户直接输入，不带"/"'
	},
	{
		name: '测试2: 鼠,龙,猴/100（带"/"）',
		userInput: '鼠,龙,猴/100',
		description: '用户直接输入，带"/"'
	},
	{
		name: '测试3: 鼠-龙-猴100（带"-"，不带"/"）',
		userInput: '鼠-龙-猴100',
		description: '用户输入，带"-"分隔符，不带"/"'
	},
	{
		name: '测试4: 鼠-龙-猴/100（带"-"和"/"）',
		userInput: '鼠-龙-猴/100',
		description: '用户输入，带"-"分隔符和"/"'
	},
	{
		name: '测试5: 鼠100（单个生肖）',
		userInput: '鼠100',
		description: '单个生肖投注'
	},
];

console.log('========================================');
console.log('投注消息端到端流程测试');
console.log('========================================\n');

testCases.forEach((testCase, index) => {
	console.log(`\n--- ${testCase.name} ---`);
	console.log(`用户输入: "${testCase.userInput}"`);
	console.log(`说明: ${testCase.description}`);
	console.log();
	
	// 步骤1：前端验证
	console.log('【步骤1】前端验证');
	const frontendValidation = validateBet(testCase.userInput);
	
	if (frontendValidation && frontendValidation.isValid) {
		console.log(`✓ 前端验证通过`);
		console.log(`  - 玩法类型: ${frontendValidation.playType}`);
		console.log(`  - 后端格式: ${frontendValidation.content}`);
		console.log(`  - 总金额: ${frontendValidation.totalAmount}元`);
		console.log(`  - 生肖: ${frontendValidation.zodiacs.join(', ')}`);
		
		// 步骤2：后端解析（模拟）
		console.log('\n【步骤2】后端解析');
		const backendParse = parseTexiao(frontendValidation.content);
		
		if (backendParse) {
			console.log(`✓ 后端解析成功`);
			console.log(`  - 玩法: ${backendParse.play_name}`);
			console.log(`  - 存储内容: ${backendParse.content}`);
		} else {
			console.log(`✗ 后端解析失败`);
			console.log(`  - 原因: 无法解析格式 "${frontendValidation.content}"`);
		}
	} else {
		console.log(`✗ 前端验证失败`);
		if (frontendValidation && frontendValidation.error) {
			console.log(`  - 错误: ${frontendValidation.error}`);
		} else {
			console.log(`  - 原因: 不是有效的投注格式`);
		}
		console.log('\n将作为普通文本消息发送');
	}
});

console.log('\n\n========================================');
console.log('测试完成');
console.log('========================================');
