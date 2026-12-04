import unittest

from release_version import Invalid, check, key, pep440


class ReleaseVersionTest(unittest.TestCase):
    def test_release_from_main(self) -> None:
        self.assertFalse(check("1.2.0", {"main", "develop"}, ["1.1.0", "1.2.0-rc.1"]))

    def test_release_off_main_is_refused(self) -> None:
        with self.assertRaisesRegex(Invalid, "on main"):
            check("1.2.0", {"develop"}, [])

    def test_rc_from_develop(self) -> None:
        self.assertTrue(check("1.2.0-rc.2", {"develop"}, ["1.2.0-rc.1", "1.1.0"]))

    def test_rc_from_a_feature_branch_is_refused(self) -> None:
        with self.assertRaisesRegex(Invalid, "develop or main"):
            check("1.2.0-rc.1", {"feat/x"}, [])

    def test_not_semver(self) -> None:
        for bad in ["1.2", "01.2.3", "1.2.3-", "v1.2.3", "1.2.3rc1"]:
            with self.subTest(bad), self.assertRaisesRegex(Invalid, "not a semantic version"):
                check(bad, {"main"}, [])

    def test_other_pre_releases_are_refused(self) -> None:
        with self.assertRaisesRegex(Invalid, "rc.N"):
            check("1.2.0-beta.1", {"develop"}, [])

    def test_must_be_newer(self) -> None:
        with self.assertRaisesRegex(Invalid, "not newer than 1.2.0"):
            check("1.2.0-rc.3", {"develop"}, ["1.2.0", "1.2.0-rc.2"])
        with self.assertRaisesRegex(Invalid, "not newer"):
            check("1.1.9", {"main"}, ["1.2.0"])

    def test_its_own_tag_is_ignored(self) -> None:
        self.assertFalse(check("1.2.0", {"main"}, ["1.2.0", "1.2.0-rc.1"]))

    def test_python_package_version(self) -> None:
        self.assertEqual(pep440("1.2.0"), "1.2.0")
        self.assertEqual(pep440("1.2.0-rc.3"), "1.2.0rc3")

    def test_precedence(self) -> None:
        ordered = ["0.1.0-rc.1", "0.1.0-rc.2", "0.1.0-rc.10", "0.1.0", "0.2.0-rc.1", "0.10.0"]
        self.assertEqual(sorted(reversed(ordered), key=key), ordered)


if __name__ == "__main__":
    unittest.main()
