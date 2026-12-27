/*
   +----------------------------------------------------------------------+
   | Copyright © The PHP Group and Contributors.                          |
   +----------------------------------------------------------------------+
   | This source file is subject to the Modified BSD License that is      |
   | bundled with this package in the file LICENSE, and is available      |
   | through the World Wide Web at <https://www.php.net/license/>.        |
   |                                                                      |
   | SPDX-License-Identifier: BSD-3-Clause                                |
   +----------------------------------------------------------------------+
   | Author: Hartmut Holzgraefe <hholzgra@php.net>                        |
   +----------------------------------------------------------------------+
 */

#include "php.h"

/* {{{ reference_levdist
 * reference implementation, only optimized for memory usage, not speed */
static bool reference_levdist(const zend_string *string1, const zend_string *string2, zend_long cost_ins, zend_long cost_rep, zend_long cost_del, zend_long *result)
{
	zend_long *p1, *p2, *tmp;
	zend_long c0, c1, c2;
	size_t i1, i2;

	if (ZSTR_LEN(string1) == 0) {
		*result = ZSTR_LEN(string2) * cost_ins;
		return true;
	}
	if (ZSTR_LEN(string2) == 0) {
		*result = ZSTR_LEN(string1) * cost_del;
		return true;
	}

	/* When all costs are equal, levenshtein fulfills the requirements of a metric, which means
	 * that the distance is symmetric. If string1 is shorter than string 2 we can save memory (and CPU time)
	 * by having shorter rows (p1 & p2). */
	if (ZSTR_LEN(string1) < ZSTR_LEN(string2) && cost_ins == cost_rep && cost_rep == cost_del) {
		const zend_string *tmp = string1;
		string1 = string2;
		string2 = tmp;
	}

	/* Each row is eight times the length of string2. */
	p1 = safe_femalloc((ZSTR_LEN(string2) + 1), sizeof(zend_long), 0, /* fallible */ true);
	if (UNEXPECTED(!p1)) {
		return false;
	}
	p2 = safe_femalloc((ZSTR_LEN(string2) + 1), sizeof(zend_long), 0, /* fallible */ true);
	if (UNEXPECTED(!p2)) {
		efree(p1);
		return false;
	}

	for (i2 = 0; i2 <= ZSTR_LEN(string2); i2++) {
		p1[i2] = i2 * cost_ins;
	}
	for (i1 = 0; i1 < ZSTR_LEN(string1) ; i1++) {
		p2[0] = p1[0] + cost_del;

		for (i2 = 0; i2 < ZSTR_LEN(string2); i2++) {
			c0 = p1[i2] + ((ZSTR_VAL(string1)[i1] == ZSTR_VAL(string2)[i2]) ? 0 : cost_rep);
			c1 = p1[i2 + 1] + cost_del;
			if (c1 < c0) {
				c0 = c1;
			}
			c2 = p2[i2] + cost_ins;
			if (c2 < c0) {
				c0 = c2;
			}
			p2[i2 + 1] = c0;
		}
		tmp = p1;
		p1 = p2;
		p2 = tmp;
	}
	c0 = p1[ZSTR_LEN(string2)];

	efree(p1);
	efree(p2);

	*result = c0;
	return true;
}
/* }}} */

#define LEVDIST_WORD_BITS (SIZEOF_ZEND_LONG * 8)

/* {{{ levdist_unit_cost
 * Bit-parallel Levenshtein distance for the case that all costs are 1 (Myers 1999, Hyyro 2003).
 * The rows of the matrix belong to the longer string and are split into blocks of one machine word.
 * Neighbouring cells differ by at most 1, so two words (pv: +1, mv: -1) hold a column of a block. */
static bool levdist_unit_cost(const zend_string *string1, const zend_string *string2, zend_long *result)
{
	/* The distance is symmetric. Use the shorter string for the columns, which need memory. */
	if (ZSTR_LEN(string1) < ZSTR_LEN(string2)) {
		const zend_string *tmp = string1;
		string1 = string2;
		string2 = tmp;
	}

	const unsigned char *s1 = (const unsigned char *) ZSTR_VAL(string1);
	const unsigned char *s2 = (const unsigned char *) ZSTR_VAL(string2);
	size_t len1 = ZSTR_LEN(string1), len2 = ZSTR_LEN(string2);
	zend_long distance = 0;

	if (len2 == 0) {
		*result = len1;
		return true;
	}

	/* Differences between neighbouring cells in the last row of the previous block. Bit 0: +1, bit 1: -1. */
	uint8_t stack_carry[64], *carry = stack_carry;
	if (len2 > sizeof(stack_carry)) {
		carry = femalloc(len2, /* fallible */ true);
		if (UNEXPECTED(!carry)) {
			return false;
		}
	}
	/* The first row of the matrix is 0, 1, 2, ... */
	memset(carry, 1, len2);

	/* The rows of the current block in which a character occurs. */
	zend_ulong match[256];

	for (size_t start = 0; start < len1; start += LEVDIST_WORD_BITS) {
		size_t rows = MIN(len1 - start, LEVDIST_WORD_BITS);
		zend_ulong pv = ~(zend_ulong) 0, mv = 0;

		/* Only the entries for characters of the shorter string are ever used. */
		for (size_t i = 0; i < len2; i++) {
			match[s2[i]] = 0;
		}
		for (size_t i = 0; i < rows; i++) {
			match[s1[start + i]] |= (zend_ulong) 1 << i;
		}

		distance = start + rows;
		for (size_t i = 0; i < len2; i++) {
			zend_ulong carry_p = carry[i] & 1, carry_m = carry[i] >> 1;
			zend_ulong eq = match[s2[i]];
			zend_ulong xv = eq | mv;
			eq |= carry_m;
			zend_ulong xh = (((eq & pv) + pv) ^ pv) | eq;
			zend_ulong ph = mv | ~(xh | pv);
			zend_ulong mh = pv & xh;

			uint8_t last_p = (ph >> (rows - 1)) & 1, last_m = (mh >> (rows - 1)) & 1;
			distance += last_p - last_m;
			carry[i] = last_p | (last_m << 1);

			ph = (ph << 1) | carry_p;
			mh = (mh << 1) | carry_m;
			pv = mh | ~(xv | ph);
			mv = ph & xv;
		}
	}

	if (carry != stack_carry) {
		efree(carry);
	}

	*result = distance;
	return true;
}
/* }}} */

/* {{{ Calculate Levenshtein distance between two strings */
PHP_FUNCTION(levenshtein)
{
	zend_string *string1, *string2;
	zend_long cost_ins = 1;
	zend_long cost_rep = 1;
	zend_long cost_del = 1;

	ZEND_PARSE_PARAMETERS_START(2, 5)
		Z_PARAM_STR(string1)
		Z_PARAM_STR(string2)
		Z_PARAM_OPTIONAL
		Z_PARAM_LONG(cost_ins)
		Z_PARAM_LONG(cost_rep)
		Z_PARAM_LONG(cost_del)
	ZEND_PARSE_PARAMETERS_END();

	zend_long distance;
	if (cost_ins == 1 && cost_rep == 1 && cost_del == 1) {
		if (UNEXPECTED(!levdist_unit_cost(string1, string2, &distance))) {
			RETURN_OOM();
		}
		RETURN_LONG(distance);
	}
	if (UNEXPECTED(!reference_levdist(string1, string2, cost_ins, cost_rep, cost_del, &distance))) {
		RETURN_OOM();
	}
	RETURN_LONG(distance);
}
/* }}} */
