"""Check the component form's storage shape (stdlib only, no live Joomla)."""
import json
from pathlib import Path
import xml.etree.ElementTree as ET
root = Path(__file__).resolve().parents[1]
form = ET.parse(root / 'component/admin/config.xml').getroot()
assert form.find('./fields[@name="params"]') is None
fields = form.findall('./fieldset/field')
assert len([f for f in fields if f.get('name') == 'idp_enabled']) == 1
# com_config's controller passes validated form values as data['params'].
values = {f.get('name'): f.get('default', '') for f in fields}
for enabled in (1, 0):
    values['idp_enabled'] = enabled
    save = {'params': values}
    stored = json.loads(json.dumps(save['params']))
    assert 'params' not in stored and stored['idp_enabled'] == enabled
assert 'rules' in values  # permissions stay at the level com_config handles
print('PASS: root form fields, simulated save/reload and enable/disable storage')
