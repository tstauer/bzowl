lib_LTLIBRARIES = leagueMatches.la

leagueMatches_la_SOURCES = \
	leagueMatches.cpp \
	core/captures.cpp \
	core/chat_lines.cpp \
	core/league_match.cpp \
	core/map_file.cpp \
	core/match_data.cpp \
	core/outbox.cpp \
	core/roster.cpp \
	core/team_names.cpp \
	core/uuid.cpp \
	core/wire.cpp
leagueMatches_la_CPPFLAGS = -I$(top_srcdir)/include -I$(top_srcdir)/plugins/plugin_utils -I$(srcdir)
leagueMatches_la_LDFLAGS = -module -avoid-version -shared
leagueMatches_la_LIBADD = $(top_builddir)/plugins/plugin_utils/libplugin_utils.la

AUTOMAKE_OPTIONS = subdir-objects
AM_CPPFLAGS = $(CONF_CPPFLAGS)
AM_CFLAGS = $(CONF_CFLAGS)
AM_CXXFLAGS = $(CONF_CXXFLAGS)

EXTRA_DIST = README.md leagueMatches.cfg core third_party

MAINTAINERCLEANFILES = Makefile.in
