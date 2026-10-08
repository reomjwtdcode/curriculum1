"""Regression cases for other programs and table layouts, independent of BSIT."""
import unittest

from extract_program_of_study import parse_tables


class ExtractorTest(unittest.TestCase):
    def test_generic_program_headers_and_continuation_with_missing_optional_columns(self):
        result = parse_tables([
            (4, [[
                ['First Year'], ['First Semester'],
                ['Subject Code', 'Course Description', 'Credit Units'],
                ['AGRI 101', 'Agriculture  Fundamentals', '3'],
            ]]),
            (5, [[
                ['AGRI 102', 'Soil Science', '4'],
                ['Total', '', '7'],
                ['Second Semester', None, None],
                ['AGRI 103', 'Crop Science', '3'],
            ]]),
        ])
        self.assertEqual(3, len(result['subjects']))
        self.assertEqual('Agriculture  Fundamentals', result['subjects'][0]['title'])
        self.assertIsNone(result['subjects'][0]['laboratory_units'])
        self.assertEqual(1, result['subjects'][1]['semester'])
        self.assertEqual(2, result['subjects'][2]['semester'])
        self.assertEqual([], result['review_notes'])

    def test_reordered_columns_and_year_words_in_a_course_title(self):
        result = parse_tables([(2, [[
            ['Second Year', None, None, None],
            ['Summer', None, None, None],
            ['Descriptive Title', 'Units', 'Prerequisite', 'Course No.'],
            ['First Year Teaching Practice', '3', '-', 'EDUC 200'],
        ]])])
        self.assertEqual('EDUC 200', result['subjects'][0]['code'])
        self.assertEqual(2, result['subjects'][0]['year_level'])
        self.assertEqual(3, result['subjects'][0]['semester'])

    def test_unrecognized_rows_and_missing_units_are_reported(self):
        result = parse_tables([(1, [[
            ['Course Code', 'Descriptive Title', 'Units'],
            ['MATH 1', 'Math', 'TBA'],
            ['', 'Unresolved row', '2'],
        ]])])
        self.assertIsNone(result['subjects'][0]['units'])
        self.assertEqual(2, len(result['review_notes']))

    def test_empty_or_unsupported_tables_fail_explicitly(self):
        with self.assertRaises(ValueError):
            parse_tables([(1, [[['Unrelated content']]])])


if __name__ == '__main__':
    unittest.main()
