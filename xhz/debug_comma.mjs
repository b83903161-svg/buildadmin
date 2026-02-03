import { validateBet } from './h5/utils/betValidator.js';

const tests = [
	'鼠,龙,猴/100',
	'鼠,龙,猴100'
];

tests.forEach(test => {
	console.log('\n测试:', test);
	const result = validateBet(test);
	console.log('isValid:', result.isValid);
	if (result.isValid) {
		console.log('playType:', result.playType);
		console.log('content:', result.content);
		console.log('zodiacs:', result.zodiacs);
		console.log('amount:', result.amount);
		console.log('totalAmount:', result.totalAmount);
	} else {
		console.log('error:', result.error);
	}
});
