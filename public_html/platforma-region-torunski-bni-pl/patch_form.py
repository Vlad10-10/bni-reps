import re
with open('process_definitions.php', 'r') as f:
    content = f.read()

new_field = """                    <div class="mb-3">
                        <label for="subjectScope" class="form-label">Zakres procesu (Subject Scope)</label>
                        <select class="form-select" id="subjectScope" name="subject_scope" required>
                            <option value="person">Osoba (Person)</option>
                            <option value="meeting">Spotkanie (Meeting)</option>
                            <option value="bni_group">Grupa BNI (BNI Group)</option>
                            <option value="organization">Organizacja (Organization)</option>
                        </select>
                    </div>
"""

content = content.replace(
    '<div class="mb-3">\n                        <label for="processName" class="form-label">Process Name</label>',
    new_field + '                    <div class="mb-3">\n                        <label for="processName" class="form-label">Process Name</label>'
)

with open('process_definitions.php', 'w') as f:
    f.write(content)

