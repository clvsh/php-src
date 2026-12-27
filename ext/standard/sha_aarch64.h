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
*/

#ifndef PHP_SHA_AARCH64_H
#define PHP_SHA_AARCH64_H

/* Run-time detection of the Armv8 SHA instructions, shared by sha1.c and ext/hash/hash_sha.c.
 *
 * configure defines HAVE_AARCH64_SHA for little-endian aarch64 on Linux and macOS if the compiler
 * can use the intrinsics in single functions, without a global -march flag. */
#ifdef HAVE_AARCH64_SHA

#include <arm_neon.h>
#ifdef __APPLE__
# include <sys/sysctl.h>
#else
# include <sys/auxv.h>
#endif

#ifdef __clang__
# define PHP_AARCH64_TARGET_SHA2 __attribute__((target("sha2")))
# define PHP_AARCH64_TARGET_SHA512 __attribute__((target("sha3")))
#else
# define PHP_AARCH64_TARGET_SHA2 __attribute__((target("+crypto")))
# define PHP_AARCH64_TARGET_SHA512 __attribute__((target("arch=armv8.2-a+sha3")))
#endif

#define PHP_AARCH64_SHA1   (1 << 0)
#define PHP_AARCH64_SHA256 (1 << 1)
#define PHP_AARCH64_SHA512 (1 << 2)

static inline int php_aarch64_sha_features(void)
{
	/* Only go through the runtime detection once. */
	static int res = -1;
	if (EXPECTED(res != -1)) {
		return res;
	}

	int features = 0;
#ifdef __APPLE__
	/* Every Mac with an Arm CPU has the SHA-1 and SHA-256 instructions. */
	features = PHP_AARCH64_SHA1 | PHP_AARCH64_SHA256;
	int has_sha512 = 0;
	size_t len = sizeof(has_sha512);
	if (sysctlbyname("hw.optional.armv8_2_sha512", &has_sha512, &len, NULL, 0) == 0 && has_sha512) {
		features |= PHP_AARCH64_SHA512;
	}
#else
	unsigned long hwcap = getauxval(AT_HWCAP);
	if (hwcap & HWCAP_SHA1) {
		features |= PHP_AARCH64_SHA1;
	}
	if (hwcap & HWCAP_SHA2) {
		features |= PHP_AARCH64_SHA256;
	}
	if (hwcap & HWCAP_SHA512) {
		features |= PHP_AARCH64_SHA512;
	}
#endif

	res = features;
	return res;
}

#endif /* HAVE_AARCH64_SHA */

#endif /* PHP_SHA_AARCH64_H */
