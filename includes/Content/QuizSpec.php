<?php
/**
 * Quiz spec: the text of a ```quiz fence in a lesson.
 *
 *     ? Which part of an ability decides who may call it?
 *     - input_schema
 *     + permission_callback
 *     - the label
 *     > WordPress calls it before execute_callback.
 *
 * "?" question, "+" right answer, "-" wrong answer, ">" explanation shown after the answer.
 * Two or more "+" lines make a "choose all" question.
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class QuizSpec
{
	/**
	 * Questions without a right answer or with fewer than two options are skipped.
	 *
	 * @return array<int, array{question: string, options: array<int, array{text: string, right: bool}>, note: string}>
	 */
	public static function parse(string $spec): array
	{
		$items = [];
		foreach (preg_split('/\R/', $spec) ?: [] as $line) {
			$line = trim($line);
			if (!preg_match('/^([?+>-])\s+(.+)$/u', $line, $m)) {
				continue;
			}
			if ($m[1] === '?') {
				$items[] = ['question' => $m[2], 'options' => [], 'note' => ''];
				continue;
			}
			$last = count($items) - 1;
			if ($last < 0) {
				continue;
			}
			if ($m[1] === '>') {
				$items[$last]['note'] = trim($items[$last]['note'] . ' ' . $m[2]);
				continue;
			}
			$items[$last]['options'][] = ['text' => $m[2], 'right' => $m[1] === '+'];
		}

		return array_values(array_filter(
			$items,
			static fn(array $item): bool => count($item['options']) > 1 && in_array(true, array_column($item['options'], 'right'), true)
		));
	}
}
