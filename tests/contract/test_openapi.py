import copy
import json
import runpy
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
compare = runpy.run_path(str(ROOT / 'script/openapi-compat'))['compare']


def spec(schema, request=False):
    operation = {'responses': {'200': {'content': {'application/json': {'schema': schema}}}}}
    if request:
        operation['parameters'] = [{'in': 'query', 'name': 'type', 'schema': schema}]
        operation['responses']['200']['content'] = {}
    return {'paths': {'/test': {'get': operation}}}


class Compatibility(unittest.TestCase):
    def test_composition_and_refs(self):
        ref = {'$ref': '#/components/schemas/Page'}
        page = {'properties': {'next': ref, 'data': {'type': 'array', 'items': {'type': 'integer'}}}}
        base = spec(ref)
        base['components'] = {'schemas': {'Page': page}}
        head = copy.deepcopy(base)
        head['components']['schemas']['Page'] = {'allOf': [
            {'properties': {'data': page['properties']['data']}}, {'properties': {'next': ref}}]}
        self.assertEqual([], compare(base, head))
        head['components']['schemas']['Page'] = {'properties': {'next': ref}}
        self.assertIn('lost data', compare(base, head)[0])

    def test_direction(self):
        for narrow, wide in [
            ({'enum': ['a']}, {'enum': ['b', 'a']}),
            ({'type': 'integer'}, {'type': 'integer', 'nullable': True}),
            ({'minimum': 1}, {'minimum': 0}),
            ({'required': ['name']}, {'required': []}),
        ]:
            with self.subTest(narrow=narrow):
                self.assertTrue(compare(spec(narrow), spec(wide)))
                self.assertFalse(compare(spec(wide), spec(narrow)))
                self.assertTrue(compare(spec(wide, True), spec(narrow, True)))
                self.assertFalse(compare(spec(narrow, True), spec(wide, True)))

    def test_missing_http_surface(self):
        original = spec({'type': 'string'}, True)
        for key in ['parameters', '200', 'get']:
            changed = copy.deepcopy(original)
            path = changed['paths']['/test']
            for location in [path['get']['responses'], path['get'], path]:
                location.pop(key, None)
            self.assertTrue(compare(original, changed))
        self.assertTrue(compare(spec({}), original))

    def test_array_properties_moved_to_items(self):
        old = spec({'type': 'array', 'properties': {'votes': {'type': 'integer'}}, 'items': {'type': 'object'}})
        current = spec({'type': 'array', 'items': {'type': 'object', 'properties': {'votes': {'type': 'integer'}}}})
        self.assertFalse(compare(old, current))
        self.assertTrue(compare(old, spec({'type': 'array', 'items': {'type': 'object'}})))

    def test_invalid(self):
        for schema in [{'$ref': '#/missing'}, {'$ref': 'external'}, {'type': 'array'}, {'allOf': []}]:
            with self.assertRaises(ValueError):
                compare(spec(schema), spec(schema))
        loop = spec({'$ref': '#/loop'})
        loop['loop'] = {'$ref': '#/loop'}
        with self.assertRaises(ValueError):
            compare(loop, loop)

    def test_generated_contract(self):
        doc = json.loads((ROOT / 'storage/api-docs/api-docs.json').read_text())
        self.assertEqual([], compare(doc, doc))
        schemas = doc['components']['schemas']
        for name in ['anime', 'anime_full']:
            self.assertCountEqual(schemas['anime_types']['enum'], schemas[name]['properties']['type']['enum'])
        for name in ['anime', 'manga']:
            parts = schemas['user_favorites']['properties'][name]['items']['allOf']
            self.assertTrue(any({'type', 'start_year'} <= part.get('properties', {}).keys() for part in parts))


if __name__ == '__main__':
    unittest.main()
